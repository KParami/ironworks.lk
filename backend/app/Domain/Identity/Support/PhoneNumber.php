<?php

namespace App\Domain\Identity\Support;

use App\Support\Api\DomainException;

/**
 * Sri Lankan mobile numbers → E.164 (+947XXXXXXXX) (FR-ID-01, BR-05).
 * Accepts the ways people type them: 0771234567, 771234567, +94 77 123 4567, 0094771234567.
 * Rejects landlines and foreign numbers: OTP login is for Sri Lankan mobiles only (also limits SMS abuse — SEC-06).
 */
final class PhoneNumber
{
    public static function normalize(string $raw): string
    {
        $digits = preg_replace('/[\s\-().]/', '', trim($raw)) ?? '';

        if (str_starts_with($digits, '+94')) {
            $national = substr($digits, 3);
        } elseif (str_starts_with($digits, '0094')) {
            $national = substr($digits, 4);
        } elseif (str_starts_with($digits, '94') && strlen($digits) === 11) {
            $national = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $national = substr($digits, 1);
        } else {
            $national = $digits;
        }

        if (preg_match('/^7[0-9]{8}$/', $national) !== 1) {
            throw new DomainException('phone.invalid', 422);
        }

        return '+94'.$national;
    }
}
