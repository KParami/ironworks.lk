<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Models\PaymentQrCode;
use App\Domain\Config\Services\ConfigService;

/**
 * Payment methods for platform invoices (IW-072). Owner decision 2026-12-07: only methods that work for payers
 * in Sri Lanka — bank transfer, cash deposit at the bank, LankaQR. Every payment is checked by finance staff
 * against the bank statement (and a second person at or above the approval amount).
 * Available = switched on for the channel (app/web) AND ready (LankaQR needs an approved QR image).
 */
class PaymentMethods
{
    public const CODES = ['bank_transfer', 'cash_deposit', 'lankaqr'];

    public function __construct(private readonly ConfigService $config) {}

    /** @return list<array{code: string, instructions: array<string, string>, extra: array<string, mixed>}> */
    public function available(string $channel): array
    {
        $v = $this->config->effectiveValues();
        $out = [];
        foreach (self::CODES as $code) {
            if (! ($v["payments.{$code}.{$channel}"] ?? false) || $this->state($code) !== 'ready') {
                continue;
            }
            $extra = match ($code) {
                'bank_transfer', 'cash_deposit' => [
                    'account_name' => $v['billing.bank_account_name'], 'bank' => $v['billing.bank_name'],
                    'branch' => $v['billing.bank_branch'], 'account_number' => $v['billing.bank_account_number'],
                ],
                'lankaqr' => ['merchant_name' => (string) $v['payments.lankaqr.merchant_name'], 'qr_version' => PaymentQrCode::active()?->id],
            };
            $out[] = ['code' => $code, 'instructions' => $v["payments.{$code}.instructions"], 'extra' => $extra];
        }

        return $out;
    }

    public function isAvailable(string $code, string $channel): bool
    {
        return in_array($code, array_column($this->available($channel), 'code'), true);
    }

    /** ready | no_bank_details | no_qr */
    public function state(string $code): string
    {
        $v = $this->config->effectiveValues();

        return match ($code) {
            'bank_transfer', 'cash_deposit' => $v['billing.bank_account_number'] === '' ? 'no_bank_details' : 'ready',
            'lankaqr' => PaymentQrCode::active() === null ? 'no_qr' : 'ready',
            default => 'no_bank_details',
        };
    }

    /** @return list<array{code: string, app: bool, web: bool, state: string}> */
    public function overview(): array
    {
        $v = $this->config->effectiveValues();

        return array_map(fn (string $code) => ['code' => $code, 'app' => (bool) $v["payments.{$code}.app"], 'web' => (bool) $v["payments.{$code}.web"], 'state' => $this->state($code)], self::CODES);
    }
}
