<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Category tree for people (enabled only) and staff edits (IW-024). */
class CategoryService
{
    public function __construct(private readonly AuditLog $audit) {}

    /** @return list<array<string, mixed>> enabled families with their enabled leaves, in the reader's language */
    public function tree(string $locale, ?string $module = null): array
    {
        // Cache plain rows, not models: the cache never unserializes PHP objects (config cache.serializable_classes = false),
        // so a cached Eloquent collection would come back broken from the database/redis stores (IW-050r).
        $rows = Cache::remember('categories.tree.rows.v'.$this->version(), 300, fn () => Category::query()->where('enabled', true)->orderBy('sort_order')
            ->get()->map(fn (Category $c) => $c->getAttributes())->all());
        $all = Category::hydrate($rows);
        $families = $all->where('level', 'family');
        $out = [];
        foreach ($families as $f) {
            $leaves = $all->where('parent_id', $f->id)->when($module !== null, fn ($c) => $c->where('module', $module));
            if ($leaves->isEmpty()) {
                continue;
            }
            $out[] = $f->toPublic($locale) + ['children' => $leaves->map(fn (Category $c) => $c->toPublic($locale))->values()->all()];
        }

        return $out;
    }

    /** Changes whenever any category changes, so caches and ETags follow staff edits at once. */
    public function version(): string
    {
        // Fingerprint of everything people can see (a few hundred rows): any edit changes it, even within one second.
        $v = Category::query()->selectRaw("md5(string_agg(code || ':' || enabled::text || ':' || title::text || ':' || sort_order::text, '|' ORDER BY code)) AS h")->value('h');

        return substr((string) $v, 0, 16);
    }

    /** @param array{title: array<string, string>, synonyms: array<string, list<string>>, enabled: bool, titles_reviewed: bool} $data */
    public function update(StaffUser $staff, Category $c, array $data): Category
    {
        if (! $staff->hasPermission(StaffPermission::ContentPublish)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $before = $c->only(['title', 'synonyms', 'enabled', 'titles_reviewed']);
        $c->forceFill([
            'title' => $data['title'], 'synonyms' => $data['synonyms'], 'enabled' => $data['enabled'], 'titles_reviewed' => $data['titles_reviewed'],
            'titles_edited' => $c->titles_edited || $data['title'] !== $c->title,
        ])->save();
        $this->audit->record('category.updated', $staff, $c, ['code' => $c->code, 'before' => $before, 'after' => $c->only(array_keys($before))]);

        return $c;
    }

    /**
     * Move a family or a sub-category one place up or down among its siblings (IW-107). The order is what people see
     * in the app and on the website (families on Services, sub-categories inside a family). Same rights and step-up as
     * other category edits; recorded in the audit log.
     */
    public function move(StaffUser $staff, Category $c, string $direction): Category
    {
        if (! $staff->hasPermission(StaffPermission::ContentPublish)) {
            throw new DomainException('auth.forbidden', 403);
        }
        if (! in_array($direction, ['up', 'down'], true)) {
            throw new DomainException('validation.failed', 422);
        }

        return DB::transaction(function () use ($staff, $c, $direction) {
            // Lock the siblings so two editors cannot interleave moves.
            $siblings = Category::query()->lockForUpdate()
                ->when($c->parent_id === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $c->parent_id))
                ->orderBy('sort_order')->orderBy('code')->get()->values();
            $i = $siblings->search(fn (Category $s) => $s->id === $c->id);
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if ($i === false || $j < 0 || $j >= $siblings->count()) {
                return $c; // already first/last: nothing to do
            }
            $before = $siblings->pluck('code')->all();
            $order = $siblings->all();
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            // Renumber 10, 20, 30… so later moves never meet equal numbers.
            foreach ($order as $n => $s) {
                $want = ($n + 1) * 10;
                if ($s->sort_order !== $want) {
                    $s->forceFill(['sort_order' => $want])->save();
                }
            }
            $this->audit->record('category.reordered', $staff, $c, ['code' => $c->code, 'direction' => $direction,
                'before' => $before, 'after' => array_map(fn (Category $s) => $s->code, $order)]);

            return $c->refresh();
        });
    }
}
