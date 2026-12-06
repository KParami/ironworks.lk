<?php

namespace App\Support\Api;

use RuntimeException;

/**
 * Thrown by domain services for expected business-rule failures
 * (e.g. "award.already_awarded" → 409). The code must have a message in lang/{en,si,ta}/errors.php.
 */
class DomainException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status = 409,
    ) {
        parent::__construct($errorCode);
    }
}
