<?php

namespace App\Domain\Files\Support;

/**
 * Checks what an upload really is and makes it safe to keep (SEC-05, T-08):
 * - real type from magic bytes must equal the declared type (a PHP script named .jpg is refused);
 * - images are decoded and re-encoded: this drops EXIF/GPS/camera data and anything hidden after
 *   the image data (polyglots), and refuses oversized "decompression bomb" images;
 * - PDFs with JavaScript, launch actions or embedded files are refused (cannot be cleaned safely).
 * Never executes, includes or interprets uploaded content.
 */
final class FileInspector
{
    /** @return array{ok: bool, bytes?: string, stripped?: bool, reason?: string} */
    public function inspect(string $bytes, string $declaredMime): array
    {
        $actual = self::detect($bytes);
        if ($actual === null || $actual !== $declaredMime) {
            return ['ok' => false, 'reason' => 'file.type_mismatch'];
        }

        return $actual === 'application/pdf' ? $this->checkPdf($bytes) : $this->reencodeImage($bytes, $actual);
    }

    public static function detect(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => 'image/png',
            strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP' => 'image/webp',
            str_starts_with($bytes, '%PDF-') => 'application/pdf',
            default => null,
        };
    }

    /** @return array{ok: bool, bytes?: string, stripped?: bool, reason?: string} */
    private function reencodeImage(string $bytes, string $mime): array
    {
        if (! extension_loaded('gd')) {
            return ['ok' => false, 'reason' => 'file.processing_unavailable'];
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return ['ok' => false, 'reason' => 'file.image_invalid'];
        }
        if ((int) config('ironworks.files.max_image_pixels') < $info[0] * $info[1]) {
            return ['ok' => false, 'reason' => 'file.image_too_large'];
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return ['ok' => false, 'reason' => 'file.image_invalid'];
        }
        if ($mime === 'image/jpeg') {
            $image = $this->applyExifOrientation($image, $bytes);
        }
        if ($mime !== 'image/jpeg') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();
        $written = match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 88),
            'image/png' => imagepng($image, null, 6),
            'image/webp' => imagewebp($image, null, 85),
        };
        $clean = (string) ob_get_clean();
        imagedestroy($image);

        return $written && $clean !== '' ? ['ok' => true, 'bytes' => $clean, 'stripped' => true] : ['ok' => false, 'reason' => 'file.image_invalid'];
    }

    /** Keeps phone photos upright after EXIF is removed (needs the optional exif extension). */
    private function applyExifOrientation(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof \GdImage ? $rotated : $image;
    }

    /** @return array{ok: bool, bytes?: string, stripped?: bool, reason?: string} */
    private function checkPdf(string $bytes): array
    {
        // Names can be hex-escaped in PDFs (#4A = J), so normalise before searching.
        $normalised = (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn ($m) => chr((int) hexdec($m[1])), $bytes);
        // Name tokens (with optional plural for EmbeddedFile[s]); the look-ahead avoids matching e.g. /JSON.
        foreach (['/JavaScript', '/JS', '/Launch', '/EmbeddedFiles?', '/RichMedia', '/XFA', '/AA'] as $danger) {
            if (preg_match('#'.$danger.'(?![A-Za-z])#', $normalised) === 1) {
                return ['ok' => false, 'reason' => 'file.unsafe_pdf'];
            }
        }
        if (! str_contains(substr($bytes, -2048), '%%EOF')) {
            return ['ok' => false, 'reason' => 'file.pdf_invalid'];
        }

        return ['ok' => true, 'bytes' => $bytes, 'stripped' => false];
    }
}
