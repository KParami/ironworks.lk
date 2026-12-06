<?php

namespace App\Domain\Config\Services;

use App\Domain\Config\Support\ConfigRegistry;

/**
 * Server-side module switches (CFG-05, ADR-017). The app hides switched-off features, but only
 * this check counts. Used on endpoints that START new activity; reading and finishing existing
 * work is never blocked by a switch ("disabled module keeps obligations").
 */
class FeatureGate
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function __construct(private readonly ConfigService $config) {}

    /** @param 'customer'|'provider'|'any' $audience */
    public function enabled(string $module, string $audience = 'any'): bool
    {
        $m = $this->module($module);
        if ($m === null) {
            return false; // unknown module = off (deny by default)
        }

        return match ($audience) {
            'customer' => $m['customer'],
            'provider' => $m['provider'],
            default => $m['customer'] || $m['provider'],
        };
    }

    /** True when the calling app build is older than the module's minimum version. */
    public function appTooOld(string $module, ?string $appVersion): bool
    {
        $m = $this->module($module);
        if ($m === null || $appVersion === null || preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,4}$/', $appVersion) !== 1) {
            return false; // web/admin callers send no app version
        }

        return version_compare($appVersion, $m['min_app_version'], '<');
    }

    /** @return array{customer: bool, provider: bool, min_app_version: string}|null */
    private function module(string $module): ?array
    {
        if (! array_key_exists($module, ConfigRegistry::MODULES)) {
            return null;
        }
        $this->values ??= $this->config->effectiveValues();

        return $this->values['module.'.$module] ?? null;
    }
}
