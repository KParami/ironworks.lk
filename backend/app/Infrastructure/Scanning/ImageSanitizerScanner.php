<?php

namespace App\Infrastructure\Scanning;

/**
 * Interim scanner for launch (IW-121, owner decision 2026-12-16): releases PICTURES only. Every picture was already
 * decoded and re-drawn from its pixels by FileInspector before it reached quarantine (metadata and anything hidden in
 * the file are dropped), so a picture that still opens as a plain JPEG/PNG/WebP is released. Anything else — PDFs, CVs,
 * documents — stays in quarantine until a real antivirus is chosen (OD-12). This is content disarm, not antivirus.
 */
final class ImageSanitizerScanner implements MalwareScanner
{
    private const IMAGES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    public function scan(string $absolutePath): string
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return self::UNAVAILABLE;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($absolutePath);
        $info = @getimagesize($absolutePath);
        if ($info === false || ! isset(self::IMAGES[$info[2]]) || self::IMAGES[$info[2]] !== $mime) {
            return self::UNAVAILABLE; // not a picture we re-drew: wait for a real scanner
        }

        return self::CLEAN;
    }

    public function name(): string
    {
        return 'image-sanitizer';
    }
}
