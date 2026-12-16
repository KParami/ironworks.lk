<?php

namespace App\Domain\Config\Support;

use App\Domain\Billing\Support\PaymentMethods;
use App\Domain\Geo\Support\SriLankaGeo;

/**
 * The only settings that exist (CFG-01, CFG-05, CFG-06, MOB-C01/C05). Defined in code so every key
 * has a reviewed type and bounds. Secrets and security limits are deliberately NOT here (CFG-06):
 * they stay in .env / config files and change only through a reviewed release.
 * Theme and home sections get their own versioned editors (IW-027); feature flags grow in IW-026.
 */
final class ConfigRegistry
{
    public const SCHEMA_VERSION = 21; // 21: SMS/email notification channels (IW-106); 20: labour location retention (IW-100); 19: material RFQs (IW-098); 18: saved searches (IW-097); 17: report and block (IW-095); 16: employment (IW-094); 15: industrial property (IW-081); 14: labour supply (IW-092); 13: building materials (IW-093); 12: equipment rental (IW-091); 11: advert rules (IW-071b); 5: retention (IW-018); 6: privacy due days (IW-018b); 7: verification validity (IW-017); 8: company, billing, mail sender (IW-028a); 9: support SLA (IW-043); 10: payment methods (IW-072)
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
        'lease' => ['customer' => false, 'provider' => false],
        'employment' => ['customer' => false, 'provider' => false],   // IW-094: legal review first (OD-14)   // IW-090: needs counsel-approved lease terms (legal kind lease_terms)
        'safety' => ['customer' => false, 'provider' => false],   // IW-095: report and block; switch on before launch (store rules)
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
            // Support SLA (BOP-03; OD-18 staffing pending). Hours count only inside business hours (Asia/Colombo).
            new ConfigDefinition('support.first_response_hours', ConfigDefinition::INT, 8, false, 'support', ['min' => 1, 'max' => 72]),
            new ConfigDefinition('support.resolution_hours', ConfigDefinition::INT, 40, false, 'support', ['min' => 4, 'max' => 240]),
            new ConfigDefinition('support.business_start_hour', ConfigDefinition::INT, 9, false, 'support', ['min' => 0, 'max' => 23]),
            new ConfigDefinition('support.business_end_hour', ConfigDefinition::INT, 17, false, 'support', ['min' => 1, 'max' => 24]),
            // Days of the week support works, 1 = Monday … 7 = Sunday, e.g. "1,2,3,4,5,6".
            new ConfigDefinition('support.business_days', ConfigDefinition::TEXT, '1,2,3,4,5', false, 'support', ['max_length' => 13, 'pattern' => '/^[1-7](,[1-7]){0,6}$/']),
            new ConfigDefinition('support.reopen_days', ConfigDefinition::INT, 7, false, 'support', ['min' => 1, 'max' => 30]),
            new ConfigDefinition('support.max_open_tickets', ConfigDefinition::INT, 5, false, 'support', ['min' => 1, 'max' => 20]),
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
        // Company details (OD-01: legal entity not yet confirmed, so everything is a setting; nothing hardcoded).
        // Public ones appear on the website footer, policy pages and invoices; the tax number is internal.
        $defs[] = new ConfigDefinition('company.trading_name', ConfigDefinition::TEXT, 'IRONWORKS.LK', true, 'company', ['max_length' => 120]);
        $defs[] = new ConfigDefinition('company.legal_name', ConfigDefinition::TEXT, '', true, 'company', ['max_length' => 160]);
        $defs[] = new ConfigDefinition('company.registration_no', ConfigDefinition::TEXT, '', true, 'company', ['max_length' => 40]);
        $defs[] = new ConfigDefinition('company.tax_id', ConfigDefinition::TEXT, '', false, 'company', ['max_length' => 40]);
        $defs[] = new ConfigDefinition('company.address', ConfigDefinition::LOCALIZED, ['en' => '', 'si' => '', 'ta' => ''], true, 'company', ['max_length' => 300]);
        $defs[] = new ConfigDefinition('company.phone', ConfigDefinition::TEXT, '', true, 'company', ['max_length' => 30]);
        $defs[] = new ConfigDefinition('company.email', ConfigDefinition::EMAIL, '', true, 'company');
        // Bank-transfer payments (OD-25: details entered by staff here; shown only to signed-in payers by the billing API, IW-074).
        $defs[] = new ConfigDefinition('billing.bank_account_name', ConfigDefinition::TEXT, '', false, 'billing', ['max_length' => 120]);
        $defs[] = new ConfigDefinition('billing.bank_name', ConfigDefinition::TEXT, '', false, 'billing', ['max_length' => 80]);
        $defs[] = new ConfigDefinition('billing.bank_branch', ConfigDefinition::TEXT, '', false, 'billing', ['max_length' => 80]);
        $defs[] = new ConfigDefinition('billing.bank_account_number', ConfigDefinition::TEXT, '', false, 'billing', ['max_length' => 40]);
        $defs[] = new ConfigDefinition('billing.payment_instructions', ConfigDefinition::LOCALIZED, ['en' => '', 'si' => '', 'ta' => ''], false, 'billing', ['max_length' => 600]);
        $defs[] = new ConfigDefinition('billing.invoice_prefix', ConfigDefinition::TEXT, 'IW', false, 'billing', ['max_length' => 10]);
        $defs[] = new ConfigDefinition('billing.payment_due_days', ConfigDefinition::INT, 7, false, 'billing', ['min' => 1, 'max' => 60]);
        // Payments at or above this amount (LKR, whole rupees) need a second finance approver (BOP-07, OD-27).
        $defs[] = new ConfigDefinition('billing.second_approval_lkr', ConfigDefinition::INT, 50000, false, 'billing', ['min' => 0, 'max' => 100000000]);
        // Off until the legal entity and tax position are confirmed (OD-01, OD-26).
        $defs[] = new ConfigDefinition('billing.invoicing_enabled', ConfigDefinition::BOOL, false, false, 'billing');
        $defs[] = new ConfigDefinition('billing.tax_enabled', ConfigDefinition::BOOL, false, false, 'billing');
        // Payment methods (IW-072, owner 2026-12-07: only methods that work for people in Sri Lanka —
        // bank transfer, cash deposit, LankaQR; no card/foreign gateways). Each switch is separate for app and website.
        foreach (PaymentMethods::CODES as $code) {
            $defs[] = new ConfigDefinition("payments.{$code}.app", ConfigDefinition::BOOL, in_array($code, ['bank_transfer', 'cash_deposit'], true), false, 'payments');
            $defs[] = new ConfigDefinition("payments.{$code}.web", ConfigDefinition::BOOL, in_array($code, ['bank_transfer', 'cash_deposit'], true), false, 'payments');
            $defs[] = new ConfigDefinition("payments.{$code}.instructions", ConfigDefinition::LOCALIZED, ['en' => '', 'si' => '', 'ta' => ''], false, 'payments', ['max_length' => 600]);
        }
        // LankaQR: the bank's merchant QR (image approved in Invoices & payments → Payment methods), then checked by staff.
        $defs[] = new ConfigDefinition('payments.lankaqr.merchant_name', ConfigDefinition::TEXT, '', false, 'payments', ['max_length' => 80]);
        // Advert rules (IW-071b, owner 2026-12-07: prices and rules are set in the admin). Placement prices are on the
        // placements themselves; these apply to every campaign. Shown to signed-in advertisers with the placements.
        $defs[] = new ConfigDefinition('ads.min_days', ConfigDefinition::INT, 1, false, 'ads', ['min' => 1, 'max' => 90]);
        $defs[] = new ConfigDefinition('ads.max_days', ConfigDefinition::INT, 90, false, 'ads', ['min' => 1, 'max' => 365]);
        $defs[] = new ConfigDefinition('ads.max_open_campaigns', ConfigDefinition::INT, 5, false, 'ads', ['min' => 1, 'max' => 50]);
        // Duration discount: from this many days (0 = no discount) the whole campaign gets this percentage off.
        $defs[] = new ConfigDefinition('ads.discount_from_days', ConfigDefinition::INT, 0, false, 'ads', ['min' => 0, 'max' => 365]);
        $defs[] = new ConfigDefinition('ads.discount_percent', ConfigDefinition::INT, 0, false, 'ads', ['min' => 0, 'max' => 90]);
        $defs[] = new ConfigDefinition('ads.terms', ConfigDefinition::LOCALIZED, ['en' => '', 'si' => '', 'ta' => ''], false, 'ads', ['max_length' => 1500]);
        // Equipment rental (IW-091): how long a provider has to answer, longest booking, open bookings per customer profile.
        $defs[] = new ConfigDefinition('rental.response_hours', ConfigDefinition::INT, 48, false, 'rental', ['min' => 6, 'max' => 168]);
        $defs[] = new ConfigDefinition('rental.max_days', ConfigDefinition::INT, 90, false, 'rental', ['min' => 1, 'max' => 365]);
        $defs[] = new ConfigDefinition('rental.max_open_bookings', ConfigDefinition::INT, 10, false, 'rental', ['min' => 1, 'max' => 50]);
        // Building materials (IW-093): hours a supplier has to confirm an order (stock is held meanwhile), open orders per customer.
        $defs[] = new ConfigDefinition('materials.response_hours', ConfigDefinition::INT, 24, false, 'materials', ['min' => 2, 'max' => 168]);
        $defs[] = new ConfigDefinition('materials.max_open_orders', ConfigDefinition::INT, 10, false, 'materials', ['min' => 1, 'max' => 50]);
        $defs[] = new ConfigDefinition('materials.max_open_rfqs', ConfigDefinition::INT, 5, false, 'materials', ['min' => 1, 'max' => 30]);
        // Labour supply (IW-092): how long a request stays open for offers, open requests per customer.
        $defs[] = new ConfigDefinition('labour.request_days', ConfigDefinition::INT, 14, false, 'labour', ['min' => 1, 'max' => 60]);
        // Website visitors who are not signed in (IW-124, owner 2026-12-17: show a little, limited, controlled from admin).
        // On: each list shows only this many results and asks to sign in for the rest. Off: visitors see full lists.
        $defs[] = new ConfigDefinition('site.guest_limit_enabled', ConfigDefinition::BOOL, true, false, 'site');
        $defs[] = new ConfigDefinition('site.guest_limit_count', ConfigDefinition::INT, 6, false, 'site', ['min' => 1, 'max' => 50]);
        $defs[] = new ConfigDefinition('labour.max_open_requests', ConfigDefinition::INT, 5, false, 'labour', ['min' => 1, 'max' => 50]);
        // SMS and email notification channels (IW-106). Off; the owner ticks which kinds go out. The SMS provider key stays
        // in the server .env (never here); only the non-secret sender ID may be set here.
        $defs[] = new ConfigDefinition('notify.sms.enabled', ConfigDefinition::BOOL, false, false, 'notifications');
        $defs[] = new ConfigDefinition('notify.sms.kinds', ConfigDefinition::KINDS, [], false, 'notifications');
        $defs[] = new ConfigDefinition('notify.sms.daily_cap', ConfigDefinition::INT, 200, false, 'notifications', ['min' => 1, 'max' => 20000]);
        $defs[] = new ConfigDefinition('notify.sms.sender_id', ConfigDefinition::TEXT, '', false, 'notifications', ['max_length' => 11, 'pattern' => '/^([A-Za-z0-9 ]{3,11})?$/']);
        $defs[] = new ConfigDefinition('notify.email.enabled', ConfigDefinition::BOOL, false, false, 'notifications');
        $defs[] = new ConfigDefinition('notify.email.kinds', ConfigDefinition::KINDS, [], false, 'notifications');
        // Labour part 3 (IW-100): days a consented check-in location is kept before it is deleted.
        $defs[] = new ConfigDefinition('labour.location_retention_days', ConfigDefinition::INT, 30, false, 'labour', ['min' => 1, 'max' => 180]);
        // Industrial property (IW-081): days before an owner must reconfirm availability, open inquiries per seeker, re-review after edits.
        $defs[] = new ConfigDefinition('property.reconfirm_days', ConfigDefinition::INT, 30, false, 'property', ['min' => 7, 'max' => 90]);
        $defs[] = new ConfigDefinition('property.max_open_inquiries', ConfigDefinition::INT, 10, false, 'property', ['min' => 1, 'max' => 50]);
        $defs[] = new ConfigDefinition('property.review_edits', ConfigDefinition::BOOL, true, false, 'property');
        $defs[] = new ConfigDefinition('property.max_saved_searches', ConfigDefinition::INT, 10, false, 'property', ['min' => 1, 'max' => 50]);
        // Employment (IW-094): days a vacancy stays published, open applications per worker.
        $defs[] = new ConfigDefinition('employment.vacancy_days', ConfigDefinition::INT, 30, false, 'employment', ['min' => 7, 'max' => 90]);
        $defs[] = new ConfigDefinition('employment.max_open_applications', ConfigDefinition::INT, 20, false, 'employment', ['min' => 1, 'max' => 100]);
        $defs[] = new ConfigDefinition('safety.max_reports_per_day', ConfigDefinition::INT, 20, false, 'safety', ['min' => 1, 'max' => 200]);
        // Email sender shown to people (OD-24: hosting mailbox). SMTP host/user/password live only in the server .env.
        $defs[] = new ConfigDefinition('mail.from_name', ConfigDefinition::TEXT, 'IRONWORKS.LK', false, 'mail', ['max_length' => 80]);
        $defs[] = new ConfigDefinition('mail.from_address', ConfigDefinition::EMAIL, '', false, 'mail');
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
