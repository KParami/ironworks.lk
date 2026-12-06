<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two owners removing each other at the same moment must not leave a business ownerless.
 * Proves the service waits for the organization's membership lock held by another connection.
 */
class OwnerLockConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_owner_change_waits_for_a_concurrent_owner_change(): void
    {
        $members = app(MembershipService::class);
        $a = User::factory()->create();
        $org = app(OrganizationService::class)->create($a, ['legal_name' => 'Lock Test', 'business_type' => 'other']);
        $b = User::factory()->create();
        $members->accept($b, $members->invite($a, $org, $b, OrgRole::Owner));
        $membershipA = Membership::where('user_id', $a->id)->sole();
        $membershipB = Membership::where('user_id', $b->id)->sole();

        // Connection 2 = "B removing A": holds the organization's membership locks.
        config(['database.connections.pgsql_second' => config('database.connections.'.config('database.default'))]);
        $second = DB::connection('pgsql_second');
        $second->beginTransaction();
        $second->select('select id from memberships where organization_id = ? for update', [$org->id]);

        // Connection 1 = "A removing B" must wait instead of reading stale owner counts.
        DB::statement("set lock_timeout = '500ms'");
        try {
            $members->revoke($a, $membershipB);
            $this->fail('Owner change did not wait for the concurrent lock.');
        } catch (QueryException $e) {
            $this->assertSame('55P03', $e->getCode()); // lock_not_available
        } finally {
            $second->update('update memberships set status = ?, revoked_at = now() where id = ?', ['revoked', $membershipA->id]);
            $second->commit();
            DB::purge('pgsql_second');
            DB::statement('set lock_timeout = 0');
        }

        // After B's change committed, A is no longer an owner, so A cannot remove the last owner.
        $this->assertSame('revoked', $membershipA->fresh()->status);
        $this->assertSame('active', $membershipB->fresh()->status);
    }
}
