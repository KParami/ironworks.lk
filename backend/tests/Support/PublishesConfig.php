<?php

namespace Tests\Support;

use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Staff\Models\StaffUser;

/**
 * Puts a published settings version in place for a test (as if an editor and a publisher had
 * approved it). Values are validated against the registry so tests cannot use impossible settings.
 */
trait PublishesConfig
{
    /** @param array<string, mixed> $values */
    protected function publishConfig(array $values): ConfigVersion
    {
        $checked = ConfigRegistry::validate($values);
        $this->assertSame([], $checked['errors'], 'Invalid test settings');
        $author = StaffUser::query()->first() ?? tap(new StaffUser(['email' => 'config-author@example.test', 'name' => 'Config Author', 'password' => bin2hex(random_bytes(12)).'Aa1']))->save();
        $version = new ConfigVersion([
            'schema_version' => ConfigRegistry::SCHEMA_VERSION,
            'values' => array_merge(app(ConfigService::class)->effectiveValues(), $checked['values']),
            'created_by_staff_id' => $author->id,
        ]);
        $version->forceFill([
            'state' => ConfigVersion::PUBLISHED,
            'version' => (int) ConfigVersion::query()->max('version') + 1,
            'published_at' => now(), 'effective_at' => now(),
        ])->save();

        return $version;
    }

    protected function setModule(string $module, bool $customer, bool $provider, string $minApp = '0.0.0'): void
    {
        $this->publishConfig(['module.'.$module => ['customer' => $customer, 'provider' => $provider, 'min_app_version' => $minApp]]);
        app()->forgetInstance(FeatureGate::class);
    }
}
