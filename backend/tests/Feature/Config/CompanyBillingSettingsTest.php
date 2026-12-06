<?php

namespace Tests\Feature\Config;

use App\Domain\Config\Support\ConfigRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-028a: company details (OD-01), bank-transfer details (OD-25) and email sender (OD-24) as admin settings. */
class CompanyBillingSettingsTest extends TestCase
{
    use PublishesConfig, RefreshDatabase;

    public function test_every_setting_has_a_label_in_three_languages(): void
    {
        foreach (array_keys(ConfigRegistry::all()) as $key) {
            $label = 'admin.config.keys.'.str_replace('.', '_', $key);
            foreach (['en', 'si', 'ta'] as $loc) {
                $this->assertNotSame($label, __($label, [], $loc), "missing {$loc} label for {$key}");
            }
        }
    }

    public function test_public_config_shows_company_details_but_never_bank_tax_or_mail_settings(): void
    {
        $this->publishConfig([
            'company.legal_name' => 'Example Steel (Pvt) Ltd',
            'company.phone' => '+94 11 000 0000',
            'company.tax_id' => 'TAX-SECRET-1',
            'billing.bank_account_number' => '000111222333',
            'billing.bank_name' => 'Example Bank',
            'mail.from_address' => 'noreply@example.test',
        ]);
        $res = $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('company.legal_name', 'Example Steel (Pvt) Ltd')
            ->assertJsonPath('company.trading_name', 'IRONWORKS.LK')
            ->assertJsonPath('company.phone', '+94 11 000 0000');
        $body = $res->getContent();
        foreach (['TAX-SECRET-1', '000111222333', 'Example Bank', 'noreply@example.test'] as $private) {
            $this->assertStringNotContainsString($private, (string) $body);
        }
        $res->assertJsonMissingPath('billing')->assertJsonMissingPath('mail');
    }

    public function test_values_are_validated(): void
    {
        $bad = ConfigRegistry::validate([
            'company.legal_name' => '<script>alert(1)</script>',
            'company.email' => 'not-an-email',
            'billing.payment_due_days' => 0,
            'billing.second_approval_lkr' => -1,
            'billing.invoice_prefix' => 'WAY-TOO-LONG-PREFIX',
            'billing.invoicing_enabled' => 'yes',
        ]);
        $this->assertEqualsCanonicalizing(
            ['company.legal_name', 'company.email', 'billing.payment_due_days', 'billing.second_approval_lkr', 'billing.invoice_prefix', 'billing.invoicing_enabled'],
            array_keys($bad['errors'])
        );
        $this->assertFalse(ConfigRegistry::defaults()['billing.invoicing_enabled']); // production invoicing off by default
    }
}
