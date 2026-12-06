<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Support\PhoneNumber;
use App\Support\Api\DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function validFormats(): array
    {
        // All in the reserved synthetic range (CLAUDE.md §5).
        return [
            'local' => ['0700001234'],
            'spaces' => ['070 000 1234'],
            'dashes' => ['070-000-1234'],
            'international' => ['+94 70 000 1234'],
            'double zero' => ['0094700001234'],
            'no plus' => ['94700001234'],
            'no leading zero' => ['700001234'],
        ];
    }

    #[DataProvider('validFormats')]
    public function test_normalizes_common_formats_to_e164(string $input): void
    {
        $this->assertSame('+94700001234', PhoneNumber::normalize($input));
    }

    public static function invalidNumbers(): array
    {
        return [
            'landline' => ['0112345678'],
            'too short' => ['0700012'],
            'too long' => ['07000012345'],
            'foreign' => ['+447000012345'],
            'letters' => ['07OOOO1234'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_rejects_non_sri_lankan_mobiles(string $input): void
    {
        try {
            PhoneNumber::normalize($input);
            $this->fail("Accepted invalid number: {$input}");
        } catch (DomainException $e) {
            $this->assertSame('phone.invalid', $e->errorCode);
            $this->assertSame(422, $e->status);
        }
    }
}
