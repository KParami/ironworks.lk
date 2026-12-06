<?php

namespace App\Domain\Config\Support;

use Illuminate\Support\Carbon;

/**
 * Home screen sections per mode (CFG-04, MOB-C02). A fixed library of section types and an
 * allowlist of in-app actions: no URLs, HTML or code can be configured, so a published home
 * screen can only arrange what the app already knows how to show safely.
 */
final class HomeSections
{
    public const MAX = 20;

    public const TYPES = ['announcement', 'banner', 'text', 'quick_actions', 'category_grid', 'featured'];

    /** In-app destinations only (deep links are validated against this list). */
    public const ACTIONS = ['post_job', 'find_providers', 'find_jobs', 'become_provider', 'my_requests', 'my_quotes', 'my_projects', 'verification', 'support', 'create_business', 'switch_mode'];

    public const STYLES = ['info', 'success', 'warning'];

    public const FEATURED = ['providers', 'tools', 'products'];

    /** @return array{customer: list<array<string, mixed>>, provider: list<array<string, mixed>>} */
    public static function defaults(): array
    {
        $t = fn (string $en, string $si, string $ta) => ['en' => $en, 'si' => $si, 'ta' => $ta];

        return [
            'customer' => [
                ['id' => 'start', 'type' => 'quick_actions', 'enabled' => true, 'title' => $t('What do you need?', 'ඔබට අවශ්‍ය කුමක්ද?', 'உங்களுக்கு என்ன தேவை?'),
                    'start_at' => null, 'end_at' => null, 'actions' => ['post_job', 'find_providers', 'my_requests']],
                ['id' => 'categories', 'type' => 'category_grid', 'enabled' => true, 'title' => $t('Popular services', 'ජනප්‍රිය සේවා', 'பிரபலமான சேவைகள்'),
                    'start_at' => null, 'end_at' => null, 'max' => 8],
            ],
            'provider' => [
                ['id' => 'start', 'type' => 'quick_actions', 'enabled' => true, 'title' => $t('Get work', 'වැඩ ලබා ගන්න', 'வேலை பெறுங்கள்'),
                    'start_at' => null, 'end_at' => null, 'actions' => ['find_jobs', 'my_quotes', 'verification']],
            ],
        ];
    }

    /**
     * Validates one mode's list. Returns the normalised list or an error code.
     *
     * @return array{ok: bool, value?: mixed, error?: string, detail?: string}
     */
    public static function validate(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MAX) {
            return ['ok' => false, 'error' => 'home'];
        }
        $out = [];
        $ids = [];
        foreach ($value as $i => $s) {
            $r = self::section($s);
            if (! $r['ok']) {
                return ['ok' => false, 'error' => $r['error'], 'detail' => (string) ($i + 1)];
            }
            if (in_array($r['value']['id'], $ids, true)) {
                return ['ok' => false, 'error' => 'home_duplicate_id', 'detail' => (string) ($i + 1)];
            }
            $ids[] = $r['value']['id'];
            $out[] = $r['value'];
        }

        return ['ok' => true, 'value' => $out];
    }

    /**
     * Sections the app should show now (enabled and inside their date window).
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public static function visible(array $sections, ?Carbon $now = null): array
    {
        $now ??= now();

        return array_values(array_filter($sections, fn (array $s) => $s['enabled']
            && ($s['start_at'] === null || Carbon::parse($s['start_at'])->lte($now))
            && ($s['end_at'] === null || Carbon::parse($s['end_at'])->gt($now))));
    }

    /** @return array{ok: bool, value?: array<string, mixed>, error?: string} */
    private static function section(mixed $s): array
    {
        if (! is_array($s) || ! in_array($s['type'] ?? null, self::TYPES, true)
            || ! is_string($s['id'] ?? null) || preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $s['id']) !== 1
            || ! is_bool($s['enabled'] ?? null)) {
            return ['ok' => false, 'error' => 'home'];
        }
        $title = self::localized($s['title'] ?? null, 80);
        if ($title === null) {
            return ['ok' => false, 'error' => 'home_text'];
        }
        [$start, $end] = [self::date($s['start_at'] ?? null), self::date($s['end_at'] ?? null)];
        if ($start === false || $end === false || ($start !== null && $end !== null && $end <= $start)) {
            return ['ok' => false, 'error' => 'home_dates'];
        }
        $base = ['id' => $s['id'], 'type' => $s['type'], 'enabled' => $s['enabled'], 'title' => $title, 'start_at' => $start, 'end_at' => $end];
        $extra = array_diff(array_keys($s), ['id', 'type', 'enabled', 'title', 'start_at', 'end_at', 'body', 'style', 'action', 'actions', 'max', 'kind', 'limit']);
        if ($extra !== []) {
            return ['ok' => false, 'error' => 'home'];
        }

        switch ($s['type']) {
            case 'announcement':
            case 'text':
                $body = self::localized($s['body'] ?? null, 300);
                $style = $s['type'] === 'announcement' ? ($s['style'] ?? 'info') : 'info';
                if ($body === null || ! in_array($style, self::STYLES, true)) {
                    return ['ok' => false, 'error' => 'home_text'];
                }

                return ['ok' => true, 'value' => $base + ['body' => $body, 'style' => $style]];
            case 'banner':
                $body = self::localized($s['body'] ?? null, 160);
                $action = $s['action'] ?? null;
                if ($body === null || ($action !== null && ! in_array($action, self::ACTIONS, true))) {
                    return ['ok' => false, 'error' => $body === null ? 'home_text' : 'home_action'];
                }

                return ['ok' => true, 'value' => $base + ['body' => $body, 'action' => $action]];
            case 'quick_actions':
                $actions = $s['actions'] ?? null;
                if (! is_array($actions) || ! array_is_list($actions) || $actions === [] || count($actions) > 6
                    || array_diff($actions, self::ACTIONS) !== [] || count(array_unique($actions)) !== count($actions)) {
                    return ['ok' => false, 'error' => 'home_action'];
                }

                return ['ok' => true, 'value' => $base + ['actions' => array_values($actions)]];
            case 'category_grid':
                $max = $s['max'] ?? 8;

                return is_int($max) && $max >= 4 && $max <= 12 ? ['ok' => true, 'value' => $base + ['max' => $max]] : ['ok' => false, 'error' => 'home'];
            default: // featured
                $kind = $s['kind'] ?? null;
                $limit = $s['limit'] ?? 6;

                return in_array($kind, self::FEATURED, true) && is_int($limit) && $limit >= 3 && $limit <= 10
                    ? ['ok' => true, 'value' => $base + ['kind' => $kind, 'limit' => $limit]] : ['ok' => false, 'error' => 'home'];
        }
    }

    /** @return array{en: string, si: string, ta: string}|null */
    private static function localized(mixed $v, int $max): ?array
    {
        $r = (new ConfigDefinition('x', ConfigDefinition::LOCALIZED, null, false, 'x', ['max_length' => $max]))->validate($v);

        return $r['ok'] ? $r['value'] : null;
    }

    /** @return string|null|false null = not set, false = invalid */
    private static function date(mixed $v): string|null|false
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (! is_string($v) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/', $v) !== 1) {
            return false;
        }

        return Carbon::parse($v)->utc()->toIso8601ZuluString();
    }
}
