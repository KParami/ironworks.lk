<?php

namespace Tests\Feature\Support;

use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\Support\BusinessHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-043 acceptance: case-bound staff access, internal notes never reach the person (FR-COM-08, BOP-03). */
class SupportTicketTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('ironworks.files.disk'));
    }

    private function staff(string $email, array $roles): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function asStaff(StaffUser $s): static
    {
        $this->flushSession();
        $now = now()->getTimestamp();

        return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    private function open(User $user, array $over = []): TestResponse
    {
        return $this->postJson('/api/v1/support/tickets', $over + ['type' => 'account', 'subject' => 'Cannot change my name', 'body' => 'The save button does nothing.'], $this->as($user, true));
    }

    private function attachment(User $user, string $state = StoredFile::CLEAN): StoredFile
    {
        $f = new StoredFile(['owner_actor_id' => $user->personalActor->id, 'uploaded_by_user_id' => $user->id, 'purpose' => 'support_attachment', 'mime' => 'image/png', 'declared_size_bytes' => 5, 'upload_expires_at' => now()]);
        $f->forceFill(['state' => $state, 'storage_key' => 'clean/'.Str::random(8), 'sha256' => str_repeat('b', 64), 'size_bytes' => 5, 'scanned_at' => now()])->save();
        Storage::disk((string) config('ironworks.files.disk'))->put($f->storage_key, 'SCREENSHOT');

        return $f;
    }

    public function test_person_opens_a_ticket_with_screenshot_gets_reference_and_due_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00', 'Asia/Colombo')); // Monday 10:00
        $user = $this->person('+94700000801', 'Saman');
        $file = $this->attachment($user);
        $res = $this->open($user, ['attachment_file_ids' => [$file->id], 'related_reference' => 'JOB-123'])->assertCreated()
            ->assertJsonPath('status', 'open')->assertJsonPath('messages.0.from', 'user')->assertJsonPath('messages.0.attachments.0.file_id', $file->id);
        $this->assertMatchesRegularExpression('/^IWT-2026-\d{6}$/', $res->json('reference'));
        $t = SupportTicket::query()->sole();
        // 8 business hours from Monday 10:00 (09:00–17:00) = Tuesday 10:00 Sri Lanka time.
        $this->assertSame('2026-12-08 10:00', $t->first_response_due_at->setTimezone('Asia/Colombo')->format('Y-m-d H:i'));
        $this->assertArrayNotHasKey('priority', $res->json());
        Carbon::setTestNow();
    }

    public function test_business_hours_skip_nights_and_weekends(): void
    {
        $clock = new BusinessHours(9, 17, [1, 2, 3, 4, 5]);
        $fri = Carbon::parse('2026-12-11 16:00', 'Asia/Colombo'); // Friday 16:00
        $this->assertSame('2026-12-14 12:00', $clock->add($fri, 4)->setTimezone('Asia/Colombo')->format('Y-m-d H:i')); // Monday 12:00
        $sat = Carbon::parse('2026-12-12 20:00', 'Asia/Colombo');
        $this->assertSame('2026-12-14 10:00', $clock->add($sat, 1)->setTimezone('Asia/Colombo')->format('Y-m-d H:i'));
        $early = Carbon::parse('2026-12-07 06:00', 'Asia/Colombo');
        $this->assertSame('2026-12-07 17:00', $clock->add($early, 8)->setTimezone('Asia/Colombo')->format('Y-m-d H:i')); // starts at 09:00, a full working day ends 17:00
    }

    public function test_tickets_are_private_and_internal_notes_never_reach_the_person(): void
    {
        $a = $this->person('+94700000802');
        $b = $this->person('+94700000803');
        $id = $this->open($a)->json('id');
        $this->getJson("/api/v1/support/tickets/{$id}", $this->as($b))->assertNotFound();
        $this->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'hi'], $this->as($b, true))->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/support/tickets', $this->as($b))->json('data'));
        $this->getJson('/api/v1/support/tickets')->assertUnauthorized();

        $agent = $this->staff('agent@example.test', [StaffRole::SupportAgent]);
        $this->asStaff($agent)->post(self::ADMIN."/support/{$id}/take");
        $this->asStaff($agent)->post(self::ADMIN."/support/{$id}/reply", ['body' => 'Customer seems to be a reseller, check history', 'action' => 'note'])->assertSessionHas('status', __('admin.support.sent_note'));
        $this->asStaff($agent)->post(self::ADMIN."/support/{$id}/reply", ['body' => 'Please update the app and try again.', 'action' => 'reply']);
        $json = $this->getJson("/api/v1/support/tickets/{$id}", $this->as($a))->assertOk()->assertJsonPath('status', 'pending_user')->json();
        $this->assertCount(2, $json['messages']);
        $this->assertSame('staff', $json['messages'][1]['from']);
        $this->assertStringNotContainsString('reseller', json_encode($json));
        $this->assertStringNotContainsString('Agent', json_encode($json)); // staff names not shown
        // Message text never goes into the audit log.
        $this->assertSame(0, DB::table('audit_events')->where('metadata', 'like', '%reseller%')->count());
    }

    public function test_conversation_resolve_rate_reopen_and_close(): void
    {
        $user = $this->person('+94700000804');
        $id = $this->open($user)->json('id');
        $agent = $this->staff('agent@example.test', [StaffRole::SupportAgent]);
        $this->asStaff($agent)->post(self::ADMIN."/support/{$id}/take");
        $this->postJson("/api/v1/support/tickets/{$id}/rating", ['score' => 5], $this->as($user))->assertStatus(409)->assertJsonPath('error.code', 'support.not_resolved');
        $this->asStaff($agent)->post(self::ADMIN."/support/{$id}/reply", ['body' => 'Fixed on our side.', 'action' => 'resolve'])->assertSessionHas('status', __('admin.support.sent_resolve'));
        $this->getJson("/api/v1/support/tickets/{$id}", $this->as($user))->assertJsonPath('status', 'resolved')->assertJsonPath('can_rate', true);
        $this->postJson("/api/v1/support/tickets/{$id}/rating", ['score' => 4, 'comment' => 'Quick'], $this->as($user))->assertOk()->assertJsonPath('rating', 4);
        $this->postJson("/api/v1/support/tickets/{$id}/rating", ['score' => 1], $this->as($user))->assertStatus(409)->assertJsonPath('error.code', 'support.already_rated');

        // Reply within the window reopens; rating is cleared for the new answer.
        $this->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'It happened again'], $this->as($user, true))->assertOk()
            ->assertJsonPath('status', 'open')->assertJsonPath('rating', null);
        $this->assertSame(1, SupportTicket::query()->find($id)->reopen_count);

        $this->asStaff($agent)->post(self::ADMIN."/support/{$id}/reply", ['body' => 'Fixed again.', 'action' => 'resolve']);
        $this->travel(8)->days();
        $this->artisan('ironworks:support-maintenance')->assertSuccessful();
        $this->getJson("/api/v1/support/tickets/{$id}", $this->as($user))->assertJsonPath('status', 'closed')->assertJsonPath('can_reply', false);
        foreach (['en', 'si', 'ta'] as $loc) {
            $this->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'hello?'], $this->as($user, true) + ['Accept-Language' => $loc])
                ->assertStatus(409)->assertJsonPath('error.code', 'support.closed')->assertJsonPath('error.message', __('errors.support.closed', [], $loc));
        }
    }

    public function test_staff_access_rules_and_case_bound_attachments(): void
    {
        $user = $this->person('+94700000805');
        $file = $this->attachment($user);
        $id = $this->open($user, ['attachment_file_ids' => [$file->id]])->json('id');
        $attId = DB::table('support_attachments')->value('id');
        $a1 = $this->staff('a1@example.test', [StaffRole::SupportAgent]);
        $a2 = $this->staff('a2@example.test', [StaffRole::SupportAgent]);
        $verifier = $this->staff('verifier@example.test', [StaffRole::Verifier]);

        foreach (['/support', "/support/{$id}", "/support/{$id}/attachments/{$attId}"] as $path) {
            $this->asStaff($verifier)->get(self::ADMIN.$path)->assertForbidden();
        }
        $this->asStaff($a1)->get(self::ADMIN.'/support')->assertOk()->assertSee(SupportTicket::query()->value('reference'));
        $this->asStaff($a1)->get(self::ADMIN."/support/{$id}")->assertOk()->assertSee($user->maskedPhone())->assertDontSee('+94700000805');
        $this->asStaff($a1)->get(self::ADMIN."/support/{$id}/attachments/{$attId}")->assertForbidden(); // not holding it
        $this->asStaff($a1)->post(self::ADMIN."/support/{$id}/take");
        $res = $this->asStaff($a1)->get(self::ADMIN."/support/{$id}/attachments/{$attId}")->assertOk();
        $this->assertSame('SCREENSHOT', $res->streamedContent());
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertDatabaseHas('audit_events', ['action' => 'support_ticket.attachment_viewed', 'actor_id' => $a1->id]);

        // Only the holder replies; assignment only to support staff.
        $this->asStaff($a2)->post(self::ADMIN."/support/{$id}/reply", ['body' => 'Hello there', 'action' => 'reply'])
            ->assertSessionHasErrors(['action' => __('errors.support.not_your_ticket')]);
        $this->asStaff($a1)->post(self::ADMIN."/support/{$id}/assign", ['staff_id' => $verifier->id])
            ->assertSessionHasErrors(['action' => __('errors.support.not_support_staff')]);
        $this->asStaff($a1)->post(self::ADMIN."/support/{$id}/assign", ['staff_id' => $a2->id])->assertSessionHas('status', __('admin.support.assigned'));
        $this->asStaff($a1)->get(self::ADMIN."/support/{$id}/attachments/{$attId}")->assertForbidden(); // no longer holder

        // Escalation raises priority and adds an internal note.
        $this->asStaff($a2)->post(self::ADMIN."/support/{$id}/escalate", ['reason' => 'Possible fraud, needs a senior look'])->assertSessionHas('status', __('admin.support.escalated'));
        $t = SupportTicket::query()->find($id);
        $this->assertTrue($t->escalated);
        $this->assertSame('high', $t->priority);
        $this->asStaff($a2)->get(self::ADMIN.'/support?view=escalated')->assertOk()->assertSee($t->reference);
        foreach (['si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $this->asStaff($a2)->get(self::ADMIN."/support/{$id}?lang={$loc}")->assertOk()->assertSee(__('admin.support.conversation'));
        }
    }

    public function test_limits_files_and_suspended_accounts(): void
    {
        $user = $this->person('+94700000806');
        $other = $this->person('+94700000807');
        $this->open($user, ['attachment_file_ids' => [$this->attachment($other)->id]])->assertNotFound(); // someone else's upload
        $this->open($user, ['attachment_file_ids' => [$this->attachment($user, StoredFile::INFECTED)->id]])->assertStatus(422)->assertJsonPath('error.code', 'support.file_not_usable');
        $this->open($user, ['type' => 'refund_me'])->assertStatus(422);

        // A suspended account can still ask for help (FR-ID-08).
        $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        for ($i = 0; $i < 5; $i++) {
            $this->open($user, ['subject' => "Appeal {$i}"])->assertCreated();
        }
        $this->open($user)->assertStatus(409)->assertJsonPath('error.code', 'support.too_many_open');

        // Revoked session.
        $h = $this->as($other);
        AuthSession::query()->where('user_id', $other->id)->get()->each(fn ($s) => app(TokenService::class)->revokeSession($s, 'user_revoked'));
        $this->getJson('/api/v1/support/tickets', $h)->assertUnauthorized();
    }

    public function test_same_idempotency_key_opens_one_ticket(): void
    {
        $user = $this->person('+94700000808');
        $h = $this->as($user) + ['Idempotency-Key' => 'support-key-'.Str::random(16)];
        $body = ['type' => 'other', 'subject' => 'Hello', 'body' => 'A question about fees'];
        $first = $this->postJson('/api/v1/support/tickets', $body, $h)->assertCreated()->json('id');
        $this->assertSame($first, $this->postJson('/api/v1/support/tickets', $body, $h)->json('id'));
        $this->assertSame(1, SupportTicket::query()->count());
    }
}
