<?php

namespace App\Domain\Identity\Support;

use App\Support\Security\Secrets;

/** Keyed hash used to find a user by phone without storing the number in plain text (PRIV-02). */
final class PhoneHasher
{
    public static function hash(string $e164): string
    {
        return Secrets::keyedHash('phone', $e164);
    }
}
