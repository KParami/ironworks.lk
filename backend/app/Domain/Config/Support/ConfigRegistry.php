<?php

namespace App\Domain\Config\Support;

/**
 * The only settings that exist (CFG-01, CFG-05, CFG-06, MOB-C01/C05). Defined in code so every key
 * has a reviewed type and bounds. Secrets and security limits are deliberately NOT here (CFG-06):
 * they stay in .env / config files and change only through a reviewed release.
 * Theme and home sections get their own versioned editors (IW-027); feature flags grow in IW-026.
 */
final class ConfigRegistry
{
    public const SCHEMA_VERSION = 1;

    /** @return array<string, ConfigDefinition> */
    public static function all(): array
    {
        $defs = [
            new ConfigDefinition('app.min_version.android', ConfigDefinition::VERSION, '0.1.0', true, 'app'),
            new ConfigDefinition('app.min_version.ios', ConfigDefinition::VERSION, '0.1.0', true, 'app'),
            new ConfigDefinition('maintenance.enabled', ConfigDefinition::BOOL, false, true, 'maintenance'),
            new ConfigDefinition('maintenance.message', ConfigDefinition::LOCALIZED, [
                'en' => 'IRONWORKS.LK is being updated. Please try again shortly.',
                'si' => 'IRONWORKS.LK යාවත්කාලීන කෙරේ. කෙටි වේලාවකින් නැවත උත්සාහ කරන්න.',
                'ta' => 'IRONWORKS.LK புதுப்பிக்கப்படுகிறது. சிறிது நேரத்தில் மீண்டும் முயற்சிக்கவும்.',
            ], true, 'maintenance', ['max_length' => 300]),
            new ConfigDefinition('announcement.enabled', ConfigDefinition::BOOL, false, true, 'announcement'),
            new ConfigDefinition('announcement.text', ConfigDefinition::LOCALIZED, ['en' => '', 'si' => '', 'ta' => ''], true, 'announcement', ['max_length' => 200]),
            new ConfigDefinition('support.email', ConfigDefinition::EMAIL, '', true, 'support'),
            new ConfigDefinition('support.hours', ConfigDefinition::LOCALIZED, ['en' => '', 'si' => '', 'ta' => ''], true, 'support', ['max_length' => 120]),
            new ConfigDefinition('limits.max_upload_mb', ConfigDefinition::INT, 20, true, 'limits', ['min' => 1, 'max' => 20]),
            new ConfigDefinition('features.business_accounts', ConfigDefinition::BOOL, true, true, 'features'),
            new ConfigDefinition('features.file_uploads', ConfigDefinition::BOOL, false, true, 'features'),
        ];
        $out = [];
        foreach ($defs as $d) {
            $out[$d->key] = $d;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_map(fn (ConfigDefinition $d) => $d->default, self::all());
    }

    /**
     * Validates a complete or partial set of values against the registry; unknown keys are errors.
     *
     * @param  array<string, mixed>  $values
     * @return array{values: array<string, mixed>, errors: array<string, string>}
     */
    public static function validate(array $values): array
    {
        $defs = self::all();
        $clean = [];
        $errors = [];
        foreach ($values as $key => $value) {
            $def = $defs[$key] ?? null;
            if ($def === null) {
                $errors[(string) $key] = 'unknown';

                continue;
            }
            $r = $def->validate($value);
            $r['ok'] ? $clean[$key] = $r['value'] : $errors[$key] = (string) $r['error'];
        }

        return ['values' => $clean, 'errors' => $errors];
    }
}
