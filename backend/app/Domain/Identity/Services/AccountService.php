<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\IndividualProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\PhoneHasher;
use App\Domain\Identity\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates or finds the one account behind a mobile number (BR-04, FR-ID-01, FR-ID-02).
 * Called by the OTP flow (IW-011) only after the code is verified.
 */
class AccountService
{
    /** Same number → same account, even if two verifications race (duplicate-mobile test, QA-01). */
    public function findOrCreateByPhone(string $rawPhone, string $locale = 'en'): User
    {
        $e164 = PhoneNumber::normalize($rawPhone);
        $hash = PhoneHasher::hash($e164);

        $existing = User::where('phone_hash', $hash)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($e164, $hash, $locale) {
                $user = User::create([
                    'phone_e164' => $e164,
                    'phone_hash' => $hash,
                    'preferred_locale' => in_array($locale, config('ironworks.locales'), true) ? $locale : 'en',
                    'status' => User::STATUS_ACTIVE,
                ]);

                $actor = Actor::create(['owner_type' => OwnerType::Individual, 'user_id' => $user->id]);
                ActorRole::create([
                    'actor_id' => $actor->id,
                    'role' => Role::Customer,
                    'status' => ActorRole::STATUS_ACTIVE,
                    'activated_at' => now(),
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request created it a moment ago: return that account.
            return User::where('phone_hash', $hash)->firstOrFail();
        }
    }

    public function setDisplayName(User $user, string $displayName): IndividualProfile
    {
        $name = trim(preg_replace('/\s+/u', ' ', $displayName) ?? '');

        return IndividualProfile::updateOrCreate(['user_id' => $user->id], ['display_name' => mb_substr($name, 0, 80)]);
    }

    public function setPreferredLocale(User $user, string $locale): void
    {
        if (in_array($locale, config('ironworks.locales'), true)) {
            $user->forceFill(['preferred_locale' => $locale])->save();
        }
    }
}
