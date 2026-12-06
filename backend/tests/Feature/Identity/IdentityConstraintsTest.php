<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Database-level rules hold even if application code has a bug (ER-01, ER-07). */
class IdentityConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private function insertActor(array $values): void
    {
        DB::transaction(fn () => DB::table('actors')->insert($values + ['id' => (string) Str::uuid(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]));
    }

    public function test_actor_must_have_exactly_one_matching_owner(): void
    {
        $user = User::factory()->create();
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $orgId, 'legal_name' => 'Test Co', 'business_type' => 'other', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        foreach ([
            ['owner_type' => 'individual'],                                                       // no owner
            ['owner_type' => 'individual', 'user_id' => $user->id, 'organization_id' => $orgId], // two owners
            ['owner_type' => 'organization', 'user_id' => $user->id],                            // wrong type
        ] as $bad) {
            try {
                $this->insertActor($bad);
                $this->fail('Invalid actor accepted: '.json_encode($bad));
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode()); // check_violation
            }
        }
    }

    public function test_unknown_role_and_status_values_are_rejected(): void
    {
        $this->expectException(QueryException::class);
        DB::table('users')->insert(['id' => (string) Str::uuid(), 'phone_e164' => 'x', 'phone_hash' => str_repeat('a', 64), 'status' => 'superuser', 'preferred_locale' => 'en']);
    }

    public function test_locale_is_limited_to_en_si_ta(): void
    {
        $this->expectException(QueryException::class);
        User::factory()->create(['preferred_locale' => 'fr']);
    }
}
