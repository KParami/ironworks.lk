<?php

namespace App\Domain\Config\Support;

use App\Domain\Geo\Support\SriLankaGeo;

/**
 * The only settings that exist (CFG-01, CFG-05, CFG-06, MOB-C01/C05). Defined in code so every key
 * has a reviewed type and bounds. Secrets and security limits are deliberately NOT here (CFG-06):
 * they stay in .env / config files and change only through a reviewed release.
 * Theme and home sections get their own versioned editors (IW-027); feature flags grow in IW-026.
 */
final class ConfigRegistry
{
    public const SCHEMA_VERSION = 7; // 5: retention periods (IW-018); 6: privacy request due days (IW-018b); 7: verification validity (IW-017)
    // 4: // 4: open districts (IW-023)
    // 3: // 3: theme tokens + home sections per mode (IW-027)
    // 2: // 2: per-module, per-mode switches replace the two boolean feature keys (IW-026)

    /**
     * Marketplace modules that can be switched on/off per mode (CFG-05, ADR-017). Switching off stops
     * NEW activity only; existing orders, disputes, refunds, support and files stay reachable.
     * Default: on where built and safe; off where an owner decision is still open.
     *
     * @var array<string, array{customer: bool, provider: bool}>
     */
    public const MODULES = [
        'business_accounts' => ['customer' => true, 'provider' => true],
        'file_uploads' => ['customer' => false, 'provider' => false],   // OD-12: no malware scanner yet
        'jobs' => ['customer' => true, 'provider' => true],
        'quotes' => ['customer' => true, 'provider' => true],
        'projects' => ['customer' => true, 'provider' => true],
        'messaging' => ['customer' => true, 'provider' => true],
        'reviews' => ['customer' => true, 'provider' => true],
        'rentals' => ['customer' => false, 'provider' => false],
        'labour' => ['customer' => false, 'provider' => false],
        'materials' => ['customer' => false, 'provider' => false],
        'property' => ['customer' => false, 'provider' => false],
        'advertising' => ['customer' => false, 'provider' => false],
    ];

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
        ];
        // Retention (OD-17 direction 2026-12-07, provisional — legal review before production). Not public.
        $defs[] = new ConfigDefinition('retention.otp_hours', ConfigDefinition::INT, 24, false, 'retention', ['min' => 1, 'max' => 168]);
        $defs[] = new ConfigDefinition('retention.token_days', ConfigDefinition::INT, 30, false, 'retention', ['min' => 1, 'max' => 365]);
        $defs[] = new ConfigDefinition('retention.idempotency_hours', ConfigDefinition::INT, 24, false, 'retention', ['min' => 24, 'max' => 168]);
        $defs[] = new ConfigDefinition('retention.closed_file_days', ConfigDefinition::INT, 30, false, 'retention', ['min' => 1, 'max' => 365]);
        $defs[] = new ConfigDefinition('retention.account_recovery_days', ConfigDefinition::INT, 30, false, 'retention', ['min' => 7, 'max' => 90]);
        $defs[] = new ConfigDefinition('retention.audit_months', ConfigDefinition::INT, 24, false, 'retention', ['min' => 12, 'max' => 120]);
        // Provisional answer time for privacy requests (OD-17 direction; legal review before production).
        $defs[] = new ConfigDefinition('privacy.request_due_days', ConfigDefinition::INT, 30, false, 'retention', ['min' => 7, 'max' => 90]);
        // How long an approval stays valid before re-verification (FR-ID-05). Internal setting.
        $defs[] = new ConfigDefinition('verification.valid_months', ConfigDefinition::INT, 24, false, 'retention', ['min' => 6, 'max' => 60]);
        $defs[] = new ConfigDefinition('geo.open_districts', ConfigDefinition::DISTRICTS, SriLankaGeo::PILOT, true, 'geo');
        $defs[] = new ConfigDefinition('theme', ConfigDefinition::THEME, ThemeTokens::defaults(), true, 'theme');
        $home = HomeSections::defaults();
        $defs[] = new ConfigDefinition('home.customer', ConfigDefinition::HOME, $home['customer'], true, 'home');
        $defs[] = new ConfigDefinition('home.provider', ConfigDefinition::HOME, $home['provider'], true, 'home');
        foreach (self::MODULES as $module => $modes) {
            $defs[] = new ConfigDefinition('module.'.$module, ConfigDefinition::MODULE, $modes + ['min_app_version' => '0.0.0'], true, 'modules');
        }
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
            $r['ok'] ? $clean[$key] = $r['value'] : $errors[$key] = (string) $r['error'].(isset($r['detail']) ? '|'.$r['detail'] : '');
        }

        return ['values' => $clean, 'errors' => $errors];
    }
}
