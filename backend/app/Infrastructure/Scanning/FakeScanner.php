<?php

namespace App\Infrastructure\Scanning;

/**
 * Local/testing only (refused elsewhere in AppServiceProvider). Treats the industry-standard
 * EICAR test string as infected and everything else as clean — no real protection.
 */
final class FakeScanner implements MalwareScanner
{
    private const EICAR_MARKER = 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE';

    public function scan(string $absolutePath): string
    {
        $content = (string) file_get_contents($absolutePath);

        return str_contains($content, self::EICAR_MARKER) ? self::INFECTED : self::CLEAN;
    }

    public function name(): string
    {
        return 'fake';
    }
}
