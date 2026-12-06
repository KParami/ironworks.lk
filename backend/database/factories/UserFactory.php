<?php

namespace Database\Factories;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\PhoneHasher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic users only. Phone numbers come from the reserved test range
 * +94700000000 – +94700009999 (CLAUDE.md §5); they must never reach a real SMS gateway.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    private static int $sequence = 0;

    public function definition(): array
    {
        $phone = sprintf('+9470000%04d', self::$sequence++ % 10000);

        return [
            'phone_e164' => $phone,
            'phone_hash' => PhoneHasher::hash($phone),
            'email' => null,
            'preferred_locale' => 'en',
            'status' => User::STATUS_ACTIVE,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => 'suspended', 'suspended_at' => now()]);
    }
}
