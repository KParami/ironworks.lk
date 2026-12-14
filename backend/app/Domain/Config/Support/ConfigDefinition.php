<?php

namespace App\Domain\Config\Support;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Notifications\Support\NotificationKinds;

/** One typed setting (CFG-01, CFG3-01). Unknown keys are rejected; no code, SQL or HTML values. */
final class ConfigDefinition
{
    public const BOOL = 'bool';

    public const INT = 'int';

    public const VERSION = 'version';       // semantic version "1.2.3"

    public const TEXT = 'text';             // short plain text, one language

    public const LOCALIZED = 'localized';   // {en, si, ta} plain text

    public const EMAIL = 'email';

    public const THEME = 'theme';           // light/dark colour tokens, contrast-checked (BRAND-01/02)

    public const HOME = 'home';             // home screen sections for one mode (CFG-04)

    public const DISTRICTS = 'districts';   // list of open district codes (OD-05)

    public const KINDS = 'kinds';           // list of notification kinds (IW-106)

    public const MODULE = 'module';         // {customer: bool, provider: bool, min_app_version: "x.y.z"} (CFG-05)

    /** @param array{min?: int, max?: int, max_length?: int, pattern?: string} $bounds */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly mixed $default,
        public readonly bool $public,
        public readonly string $group,
        public readonly array $bounds = [],
    ) {}

    /** @return array{ok: bool, value?: mixed, error?: string} */
    public function validate(mixed $value): array
    {
        $maxLen = (int) ($this->bounds['max_length'] ?? 300);

        return match ($this->type) {
            self::BOOL => is_bool($value) ? ['ok' => true, 'value' => $value] : ['ok' => false, 'error' => 'bool'],
            self::INT => is_int($value) && $value >= ($this->bounds['min'] ?? PHP_INT_MIN) && $value <= ($this->bounds['max'] ?? PHP_INT_MAX)
                ? ['ok' => true, 'value' => $value] : ['ok' => false, 'error' => 'int_range'],
            self::VERSION => is_string($value) && preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,4}$/', $value) === 1
                ? ['ok' => true, 'value' => $value] : ['ok' => false, 'error' => 'version'],
            self::EMAIL => is_string($value) && ($value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false) && strlen($value) <= 190
                ? ['ok' => true, 'value' => $value] : ['ok' => false, 'error' => 'email'],
            self::TEXT => is_string($value) && self::plain($value) && mb_strlen($value) <= $maxLen
                && (! isset($this->bounds['pattern']) || preg_match($this->bounds['pattern'], trim($value)) === 1)
                ? ['ok' => true, 'value' => trim($value)] : ['ok' => false, 'error' => 'text'],
            self::LOCALIZED => $this->validateLocalized($value, $maxLen),
            self::MODULE => $this->validateModule($value),
            self::THEME => ThemeTokens::validate($value),
            self::DISTRICTS => $this->validateDistricts($value),
            self::KINDS => is_array($value) && array_is_list($value) && array_diff($value, NotificationKinds::ALL) === []
                ? ['ok' => true, 'value' => array_values(array_intersect(NotificationKinds::ALL, $value))] : ['ok' => false, 'error' => 'kinds'],
            self::HOME => HomeSections::validate($value),
            default => ['ok' => false, 'error' => 'type'],
        };
    }

    /** @return array{ok: bool, value?: mixed, error?: string} */
    private function validateLocalized(mixed $value, int $maxLen): array
    {
        if (! is_array($value) || array_diff(array_keys($value), ['en', 'si', 'ta']) !== []) {
            return ['ok' => false, 'error' => 'localized'];
        }
        $out = [];
        foreach (['en', 'si', 'ta'] as $loc) {
            $text = $value[$loc] ?? '';
            if (! is_string($text) || ! self::plain($text) || mb_strlen($text) > $maxLen) {
                return ['ok' => false, 'error' => 'localized'];
            }
            $out[$loc] = trim($text);
        }

        return ['ok' => true, 'value' => $out];
    }

    /** @return array{ok: bool, value?: mixed, error?: string} */
    private function validateModule(mixed $value): array
    {
        if (! is_array($value) || array_diff(array_keys($value), ['customer', 'provider', 'min_app_version']) !== []
            || ! is_bool($value['customer'] ?? null) || ! is_bool($value['provider'] ?? null)
            || ! is_string($value['min_app_version'] ?? null) || preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,4}$/', $value['min_app_version']) !== 1) {
            return ['ok' => false, 'error' => 'module'];
        }

        return ['ok' => true, 'value' => ['customer' => $value['customer'], 'provider' => $value['provider'], 'min_app_version' => $value['min_app_version']]];
    }

    /** @return array{ok: bool, value?: mixed, error?: string} */
    private function validateDistricts(mixed $value): array
    {
        $known = array_keys(SriLankaGeo::DISTRICTS);
        if (! is_array($value) || ! array_is_list($value) || array_diff($value, $known) !== [] || count(array_unique($value)) !== count($value)) {
            return ['ok' => false, 'error' => 'districts'];
        }

        // Keep the official order so diffs and ETags are stable.
        return ['ok' => true, 'value' => array_values(array_intersect($known, $value))];
    }

    /** Plain text only: no markup, no control characters (CFG-01 "no unrestricted HTML"). */
    private static function plain(string $s): bool
    {
        return ! preg_match('/[<>]|[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $s) && mb_check_encoding($s, 'UTF-8');
    }
}
