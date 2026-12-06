<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Tests\TestCase;

/** Every translation file has the same keys in en, si and ta, with no empty values (LOC-01, TR5-01). */
class LocalizationFilesTest extends TestCase
{
    public function test_all_locales_have_identical_non_empty_keys(): void
    {
        $files = collect(glob(lang_path('en/*.php')))->map(fn ($f) => basename($f));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $en = array_keys(Arr::dot(require lang_path("en/{$file}")));
            foreach (['si', 'ta'] as $locale) {
                $path = lang_path("{$locale}/{$file}");
                $this->assertFileExists($path, "Missing {$locale}/{$file}");
                $other = Arr::dot(require $path);
                $this->assertEqualsCanonicalizing($en, array_keys($other), "Key mismatch in {$locale}/{$file}");
                foreach ($other as $key => $value) {
                    $this->assertNotSame('', trim((string) $value), "Empty {$locale}/{$file}: {$key}");
                }
            }
        }
    }
}
