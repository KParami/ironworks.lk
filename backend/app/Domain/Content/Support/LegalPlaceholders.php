<?php

namespace App\Domain\Content\Support;

/**
 * Placeholders allowed in legal texts, e.g. {{company.legal_name}}. They point at approved Settings, are filled in when a
 * version is published, and the result is frozen with that version (a later settings change needs a new version).
 * Publishing is refused while a used setting is empty or an unknown placeholder is present.
 */
final class LegalPlaceholders
{
    public const KEYS = [
        'company.legal_name', 'company.trading_name', 'company.registration_no', 'company.address', 'company.email', 'company.phone',
        'support.email', 'retention.account_recovery_days', 'retention.audit_months', 'privacy.request_due_days',
    ];

    private const PATTERN = '/\{\{\s*([a-z0-9_.]+)\s*\}\}/';

    /** @param array<string, string> $texts @return list<string> placeholders used, in order of first use */
    public static function used(array $texts): array
    {
        $found = [];
        foreach ($texts as $t) {
            preg_match_all(self::PATTERN, (string) $t, $m);
            foreach ($m[1] as $k) {
                $found[$k] = true;
            }
        }

        return array_keys($found);
    }

    /** @param list<string> $used @return list<string> */
    public static function unknown(array $used): array
    {
        return array_values(array_diff($used, self::KEYS));
    }

    /** @param list<string> $used @param array<string, mixed> $values @return list<string> keys whose setting is empty (in any language for localized values) */
    public static function missing(array $used, array $values): array
    {
        $missing = [];
        foreach (array_intersect($used, self::KEYS) as $k) {
            $v = $values[$k] ?? null;
            $empty = is_array($v) ? trim((string) ($v['en'] ?? '')) === '' : trim((string) $v) === '';
            if ($empty) {
                $missing[] = $k;
            }
        }

        return array_values($missing);
    }

    /** @param array<string, mixed> $values */
    public static function fill(string $text, string $locale, array $values): string
    {
        return (string) preg_replace_callback(self::PATTERN, function (array $m) use ($locale, $values): string {
            $v = $values[$m[1]] ?? '';
            if (is_array($v)) {
                $v = trim((string) ($v[$locale] ?? '')) !== '' ? $v[$locale] : ($v['en'] ?? '');
            }

            return (string) $v;
        }, $text);
    }
}
