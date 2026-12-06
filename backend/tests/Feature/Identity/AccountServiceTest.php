<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Support\PhoneHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountServiceTest extends TestCase
{
    use RefreshDatabase;

    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = app(AccountService::class);
    }

    public function test_new_number_creates_account_with_personal_actor_and_customer_role(): void
    {
        $user = $this->accounts->findOrCreateByPhone('0700000101', 'si');

        $this->assertSame('+94700000101', $user->phone_e164);
        $this->assertSame('si', $user->preferred_locale);
        $actor = $user->personalActor;
        $this->assertSame(OwnerType::Individual, $actor->owner_type);
        $this->assertTrue($actor->hasActiveRole(Role::Customer));
    }

    public function test_same_number_in_another_format_returns_the_same_account(): void
    {
        $a = $this->accounts->findOrCreateByPhone('0700000102');
        $b = $this->accounts->findOrCreateByPhone('+94 70 000 0102');

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, User::count());
        $this->assertSame(1, Actor::count());
    }

    public function test_existing_row_created_by_a_parallel_request_is_reused(): void
    {
        // Simulates the losing side of a race: the row already exists when we try to insert.
        $existing = User::factory()->create(['phone_e164' => '+94700000103', 'phone_hash' => PhoneHasher::hash('+94700000103')]);

        $this->assertSame($existing->id, $this->accounts->findOrCreateByPhone('0700000103')->id);
    }

    public function test_phone_number_is_encrypted_at_rest_and_never_serialized(): void
    {
        $user = $this->accounts->findOrCreateByPhone('0700000104');

        $raw = DB::table('users')->where('id', $user->id)->value('phone_e164');
        $this->assertStringNotContainsString('700000104', $raw);
        $this->assertArrayNotHasKey('phone_e164', $user->toArray());
        $this->assertArrayNotHasKey('phone_hash', $user->toArray());
        $this->assertStringNotContainsString('700000104', $user->toJson());
        $this->assertSame('+9470*****04', $user->maskedPhone());
    }

    public function test_unsupported_locale_falls_back_to_english(): void
    {
        $this->assertSame('en', $this->accounts->findOrCreateByPhone('0700000105', 'fr')->preferred_locale);
    }

    public function test_display_name_is_trimmed_and_limited(): void
    {
        $user = $this->accounts->findOrCreateByPhone('0700000106');
        $profile = $this->accounts->setDisplayName($user, "  Nimal   Perera \n".str_repeat('x', 100));

        $this->assertStringStartsWith('Nimal Perera x', $profile->display_name);
        $this->assertSame(80, mb_strlen($profile->display_name));
    }
}
