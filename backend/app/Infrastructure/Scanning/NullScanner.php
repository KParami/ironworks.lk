<?php

namespace App\Infrastructure\Scanning;

/** No scanner configured: nothing is ever declared clean, so files stay in quarantine (fail closed). */
final class NullScanner implements MalwareScanner
{
    public function scan(string $absolutePath): string
    {
        return self::UNAVAILABLE;
    }

    public function name(): string
    {
        return 'none';
    }
}
