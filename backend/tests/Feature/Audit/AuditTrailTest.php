<?php

namespace Tests\Feature\Audit;

use App\Domain\Audit\Models\AuditEvent;
use App\Domain\Audit\Services\AuditLog;
use App\Domain\Audit\Services\AuditVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** SEC-07: append-only, hash-chained audit trail with tamper detection and alerting. */
class AuditTrailTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    public function test_events_form_a_verifiable_chain(): void
    {
        $log = app(AuditLog::class);
        $a = $log->record('test.first', null, null, ['n' => 1]);
        $b = $log->record('test.second', null, null, ['nested' => ['z' => 1, 'a' => 'x']]);
        $this->assertSame(AuditLog::GENESIS, $a->prev_hash);
        $this->assertSame($a->hash, $b->prev_hash);
        $this->assertSame(['checked' => 2, 'broken_seq' => null, 'reason' => null], app(AuditVerifier::class)->verify());
        $this->artisan('ironworks:audit-verify')->assertSuccessful();
    }

    public function test_database_refuses_update_delete_and_truncate(): void
    {
        $event = app(AuditLog::class)->record('test.event');
        foreach ([
            fn () => DB::table('audit_events')->where('id', $event->id)->update(['action' => 'forged']),
            fn () => DB::table('audit_events')->where('id', $event->id)->delete(),
            fn () => DB::statement('TRUNCATE audit_events'),
        ] as $attempt) {
            try {
                DB::transaction($attempt); // savepoint keeps the test transaction usable
                $this->fail('Change to the audit trail was accepted');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
        $this->assertSame('test.event', AuditEvent::query()->findOrFail($event->id)->action);
    }

    public function test_model_refuses_changes_too(): void
    {
        $event = app(AuditLog::class)->record('test.event');
        $this->expectException(LogicException::class);
        $event->update(['action' => 'forged']);
    }

    public function test_tampering_by_someone_who_bypasses_the_trigger_is_detected_and_alerted(): void
    {
        config(['ironworks.security.alert_email' => 'security@example.test', 'mail.default' => 'array']);
        $log = app(AuditLog::class);
        $log->record('test.one');
        $two = $log->record('test.two', null, null, ['amount' => '100.00']);
        $log->record('test.three');

        // Simulates a database owner editing history directly.
        DB::statement('ALTER TABLE audit_events DISABLE TRIGGER audit_events_no_update_delete');
        DB::table('audit_events')->where('id', $two->id)->update(['metadata' => json_encode(['amount' => '1.00'])]);
        DB::statement('ALTER TABLE audit_events ENABLE TRIGGER audit_events_no_update_delete');

        $result = app(AuditVerifier::class)->verify();
        $this->assertSame($two->fresh()->seq, $result['broken_seq']);
        $this->assertSame('event content was changed', $result['reason']);

        $this->artisan('ironworks:audit-verify')->assertFailed();
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('audit_chain_broken', $sent[0]->getOriginalMessage()->getSubject());
    }

    public function test_a_removed_event_is_detected(): void
    {
        $log = app(AuditLog::class);
        $log->record('test.one');
        $two = $log->record('test.two');
        $log->record('test.three');
        DB::statement('ALTER TABLE audit_events DISABLE TRIGGER audit_events_no_update_delete');
        DB::table('audit_events')->where('id', $two->id)->delete();
        DB::statement('ALTER TABLE audit_events ENABLE TRIGGER audit_events_no_update_delete');

        $result = app(AuditVerifier::class)->verify();
        $this->assertSame(1, $result['checked']);
        $this->assertStringContainsString('missing', (string) $result['reason']);
    }

    public function test_metadata_is_redacted_before_it_is_stored(): void
    {
        $nic = implode('', ['8', '5', '1', '2', '3', '4', '5', '6', '7']).'V';
        $event = app(AuditLog::class)->record('test.redaction', null, null, [
            'phone' => '+94700000001',
            'note' => 'called +94700000002 about '.$nic,
            'refresh_token' => 'iwr_abcdefghijklmnopqrstuvwxyz',
            'nested' => ['password' => 'x', 'kept' => 'visible'],
        ]);
        $raw = (string) DB::table('audit_events')->where('id', $event->id)->value('metadata');
        foreach (['+94700000001', '+94700000002', $nic, 'iwr_abc', '"x"'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
        $this->assertStringContainsString('visible', $raw);
        $this->assertTrue(app(AuditVerifier::class)->verify()['broken_seq'] === null);
    }

    public function test_staff_sign_in_events_carry_request_and_hashed_ip_but_no_email(): void
    {
        $staff = $this->enrolled();
        $this->post(self::ADMIN.'/login', ['email' => 'nobody@example.test', 'password' => 'Wrong-one-1A']);
        $this->signIn($staff);

        $failed = AuditEvent::query()->where('action', 'staff.login_failed')->firstOrFail();
        $this->assertSame('system', $failed->actor_type);
        $this->assertSame(['reason' => 'unknown_account'], $failed->metadata);
        $ok = AuditEvent::query()->where('action', 'staff.login_succeeded')->firstOrFail();
        $this->assertSame('staff', $ok->actor_type);
        $this->assertSame($staff->id, $ok->actor_id);
        $this->assertSame(64, strlen((string) $ok->ip_hash));
        $this->assertNotEmpty($ok->request_id);
        $this->assertStringNotContainsString('example.test', (string) DB::table('audit_events')->pluck('metadata')->implode(' '));
    }

    public function test_business_and_session_actions_are_audited(): void
    {
        $owner = $this->person('+94700000001', 'Owner');
        $this->person('+94700000002', 'Worker');
        $org = $this->postJson('/api/v1/organizations', ['legal_name' => 'Audit Steel', 'business_type' => 'sole_proprietor'], $this->as($owner, true))
            ->assertCreated()->json('id');
        $this->postJson("/api/v1/organizations/{$org}/members", ['phone' => '0700000002', 'org_role' => 'supervisor'], $this->as($owner, true))
            ->assertStatus(202);
        $this->postJson('/api/v1/auth/logout', [], $this->as($owner))->assertNoContent();

        $actions = AuditEvent::query()->orderBy('seq')->pluck('action')->all();
        foreach (['auth.signed_in', 'organization.created', 'membership.invited', 'auth.session_revoked'] as $expected) {
            $this->assertContains($expected, $actions);
        }
        $this->assertNull(app(AuditVerifier::class)->verify()['broken_seq']);
    }
}
