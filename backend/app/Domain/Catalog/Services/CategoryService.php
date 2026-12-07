<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\Cache;

/** Category tree for people (enabled only) and staff edits (IW-024). */
class CategoryService
{
    public function __construct(private readonly AuditLog $audit) {}

    /** @return list<array<string, mixed>> enabled families with their enabled leaves, in the reader's language */
    public function tree(string $locale, ?string $module = null): array
    {
        $all = Cache::remember('categories.tree.v'.$this->version(), 300, fn () => Category::query()->where('enabled', true)->orderBy('sort_order')->get());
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
}
