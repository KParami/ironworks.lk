<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Category;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Category seed import (IW-024, CAT-06). Validates the whole file first, then inserts new codes and updates seed-owned
 * fields. Never deletes, never changes a code, never overwrites titles staff edited, never re-enables a category staff
 * switched off. Running it twice changes nothing.
 */
class CategoryImporter
{
    private const MODULE = ['service_request' => 'service_request', 'materials' => 'materials', 'labour' => 'labour', 'rental' => 'rental', 'property' => 'property'];

    /** @return array{created: int, updated: int, unchanged: int} */
    public function import(string $path, bool $dryRun = false): array
    {
        $rows = $this->read($path);
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

        $run = function () use ($rows, &$result) {
            $ids = Category::query()->pluck('id', 'code')->all();
            foreach ($rows as $i => $r) {
                $existing = Category::query()->where('code', $r['code'])->first();
                $seed = [
                    'level' => $r['level'], 'sort_order' => $i, 'module' => $r['module'], 'role' => $r['role'],
                    'verification_level' => $r['verification_level'], 'alert_tags' => $r['alert_tags'],
                    'parent_id' => $r['parent_code'] === '' ? null : ($ids[$r['parent_code']] ?? null),
                ];
                if ($existing === null) {
                    $c = new Category;
                    $c->forceFill($seed + ['code' => $r['code'], 'title' => $r['title'], 'synonyms' => ['en' => [], 'si' => [], 'ta' => []], 'enabled' => $r['enabled']])->save();
                    $ids[$c->code] = $c->id;
                    $result['created']++;

                    continue;
                }
                // Staff set the display order in the admin console (IW-107); a re-import never resets it.
                unset($seed['sort_order']);
                $existing->forceFill($seed);
                if (! $existing->titles_edited) {
                    $existing->title = $r['title'];
                }
                if ($existing->isDirty()) {
                    $existing->save();
                    $result['updated']++;
                } else {
                    $result['unchanged']++;
                }
            }
        };

        if ($dryRun) {
            DB::beginTransaction();
            try {
                $run();
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction($run);
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function read(string $path): array
    {
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            throw new DomainException('categories.file_missing', 422);
        }
        $header = fgetcsv($fh, escape: '\\');
        $header[0] = preg_replace('/^\x{FEFF}/u', '', (string) $header[0]);
        $rows = [];
        $codes = [];
        while (($line = fgetcsv($fh, escape: '\\')) !== false) {
            if ($line === [null]) {
                continue;
            }
            $r = array_combine($header, array_pad($line, count($header), ''));
            $code = trim((string) $r['code']);
            $parent = trim((string) $r['parent_code']);
            $level = trim((string) $r['level']);
            $module = self::MODULE[strtok(trim((string) $r['workflow']), ' ')] ?? null;
            $title = ['en' => trim((string) $r['title_en']), 'si' => trim((string) $r['title_si']), 'ta' => trim((string) $r['title_ta'])];
            $ok = preg_match('/^[A-Z](\.[0-9]{2})?$/', $code) === 1 && ! isset($codes[$code]) && in_array($level, ['family', 'leaf'], true)
                && ($level === 'family') === ($parent === '') && ($parent === '' || isset($codes[$parent])) && $module !== null
                && $title['en'] !== '' && max(array_map('mb_strlen', $title)) <= 120 && preg_match('/[<>]/', implode('', $title)) === 0;
            if (! $ok) {
                fclose($fh);
                throw new DomainException('categories.invalid_row', 422);
            }
            $codes[$code] = true;
            $rows[] = ['code' => $code, 'parent_code' => $parent, 'level' => $level, 'module' => $module, 'title' => $title,
                'role' => trim((string) $r['role_eligibility']), 'verification_level' => mb_substr(trim((string) $r['verification_level']), 0, 60),
                'alert_tags' => array_values(array_filter(array_map('trim', explode(';', (string) $r['alert_tags'])))),
                'enabled' => strtolower(trim((string) $r['proposed_pilot_enabled'])) === 'yes'];
        }
        fclose($fh);

        return $rows;
    }
}
