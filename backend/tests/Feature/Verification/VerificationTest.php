<?php

namespace Tests\Feature\Verification;

use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Domain\Verification\Models\VerificationCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-017 acceptance: "Provider A cannot see B's evidence" + case-bound staff viewer (FR-ID-05/06, TRUST5-01/04). */
class VerificationTest extends TestCase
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

    private function asStaff(StaffUser $s, bool $stepUp = true): static
    {
        $this->flushSession();
        $now = now()->getTimestamp();
        $session = [Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now];
        if ($stepUp) {
            $session['staff.step_up_at'] = $now;
        }

        return $this->withSession($session);
    }

    /** A person with a pending SERVICE_PROVIDER role. @return array{0: User, 1: string} */
    private function provider(string $phone): array
    {
        $user = $this->person($phone, 'Nimal');
        $actorId = $user->personalActor->id;
        $this->postJson("/api/v1/actors/{$actorId}/roles", ['role' => 'SERVICE_PROVIDER'], $this->as($user, true) + ['X-Actor-Id' => $actorId])->assertSuccessful();

        return [$user, $actorId];
    }

    private function h(User $user, string $actorId, bool $idem = false): array
    {
        return $this->as($user, $idem) + ['X-Actor-Id' => $actorId];
    }

    private function file(User $user, string $actorId, string $state = StoredFile::CLEAN): StoredFile
    {
        $f = new StoredFile(['owner_actor_id' => $actorId, 'uploaded_by_user_id' => $user->id, 'purpose' => 'verification_document', 'mime' => 'image/png', 'declared_size_bytes' => 5, 'upload_expires_at' => now()]);
        $f->forceFill(['state' => $state, 'storage_key' => 'clean/'.uniqid(), 'sha256' => str_repeat('a', 64), 'size_bytes' => 5, 'scanned_at' => now()])->save();
        Storage::disk((string) config('ironworks.files.disk'))->put($f->storage_key, 'PNGDATA');

        return $f;
    }

    /** Opens, attaches one clean NIC image and submits. Returns the case ID. */
    private function submitted(User $user, string $actorId): string
    {
        $id = $this->postJson('/api/v1/verification-cases', ['role' => 'SERVICE_PROVIDER'], $this->h($user, $actorId, true))->assertCreated()->json('id');
        $this->postJson("/api/v1/verification-cases/{$id}/documents", ['file_id' => $this->file($user, $actorId)->id, 'kind' => 'nic_front'], $this->h($user, $actorId, true))->assertCreated();
        $this->postJson("/api/v1/verification-cases/{$id}/submit", ['note' => 'Welding since 2010'], $this->h($user, $actorId, true))->assertOk()->assertJsonPath('status', 'submitted');

        return $id;
    }

    public function test_full_flow_approval_activates_the_role_and_shows_only_scope_and_date(): void
    {
        [$user, $actorId] = $this->provider('+94700000701');
        $this->assertSame(ActorRole::STATUS_PENDING_VERIFICATION, ActorRole::query()->where('actor_id', $actorId)->where('role', 'SERVICE_PROVIDER')->value('status'));

        $id = $this->postJson('/api/v1/verification-cases', ['role' => 'SERVICE_PROVIDER'], $this->h($user, $actorId, true))->assertCreated()->assertJsonPath('status', 'draft')->json('id');
        $this->postJson('/api/v1/verification-cases', ['role' => 'SERVICE_PROVIDER'], $this->h($user, $actorId, true))->assertOk()->assertJsonPath('id', $id);
        $this->postJson("/api/v1/verification-cases/{$id}/submit", [], $this->h($user, $actorId, true))->assertStatus(422)->assertJsonPath('error.code', 'verification.documents_required');
        $doc = $this->postJson("/api/v1/verification-cases/{$id}/documents", ['file_id' => $this->file($user, $actorId)->id, 'kind' => 'nic_front'], $this->h($user, $actorId, true))
            ->assertCreated()->json('documents.0.id');
        $this->postJson("/api/v1/verification-cases/{$id}/submit", ['note' => 'Gate fabrication'], $this->h($user, $actorId, true))->assertOk()->assertJsonPath('status', 'submitted');
        // Submitted: documents are frozen.
        $this->deleteJson("/api/v1/verification-cases/{$id}/documents/{$doc}", [], $this->h($user, $actorId))->assertStatus(409)->assertJsonPath('error.code', 'verification.not_editable');

        $verifier = $this->staff('verifier@example.test', [StaffRole::Verifier]);
        $this->asStaff($verifier)->get(self::ADMIN.'/verification')->assertOk()->assertSee('Nimal');
        $this->asStaff($verifier)->get(self::ADMIN."/verification/{$id}/documents/{$doc}")->assertForbidden(); // not taken yet
        $this->asStaff($verifier)->post(self::ADMIN."/verification/{$id}/take")->assertSessionHas('status', __('admin.verification.taken'));
        $res = $this->asStaff($verifier)->get(self::ADMIN."/verification/{$id}/documents/{$doc}")->assertOk();
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertSame('PNGDATA', $res->streamedContent());
        $this->assertDatabaseHas('audit_events', ['action' => 'verification.document_viewed', 'actor_id' => $verifier->id]);

        $this->asStaff($verifier)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'approve', 'scope' => [], 'staff_note' => 'x'])
            ->assertSessionHasErrors(['action' => __('errors.verification.invalid_scope')]);
        $this->asStaff($verifier)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'approve', 'scope' => ['identity'], 'staff_note' => 'Matched NIC photo with selfie'])
            ->assertSessionHas('status', __('admin.verification.decided_approve'));
        $this->assertSame(ActorRole::STATUS_ACTIVE, ActorRole::query()->where('actor_id', $actorId)->where('role', 'SERVICE_PROVIDER')->value('status'));
        // After the decision the document is closed again, even for the reviewer.
        $this->asStaff($verifier)->get(self::ADMIN."/verification/{$id}/documents/{$doc}")->assertForbidden();

        $case = $this->getJson("/api/v1/verification-cases/{$id}", $this->h($user, $actorId))->assertOk()
            ->assertJsonPath('status', 'approved')->assertJsonPath('scope', ['identity'])->json();
        $this->assertArrayNotHasKey('staff_note', $case);
        $this->assertStringNotContainsString('Matched NIC', json_encode($case));
        $role = collect($this->getJson('/api/v1/me', $this->as($user))->json('actors.0.roles'))->firstWhere('role', 'SERVICE_PROVIDER');
        $this->assertSame(['identity'], $role['verification_scope']['scope']);
        $this->assertNotEmpty($role['verification_scope']['checked_at']);
        $this->assertSame('active', $this->getJson('/api/v1/me', $this->as($user))->json('actors.0.provider_status'));
    }

    public function test_provider_a_cannot_see_or_use_b_evidence(): void
    {
        [$a, $actorA] = $this->provider('+94700000702');
        [$b, $actorB] = $this->provider('+94700000703');
        $caseA = $this->submitted($a, $actorA);
        $fileA = $this->file($a, $actorA);

        $this->getJson("/api/v1/verification-cases/{$caseA}", $this->h($b, $actorB))->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/verification-cases', $this->h($b, $actorB))->json('data'));
        $this->getJson("/api/v1/verification-cases/{$caseA}", $this->h($b, $actorA))->assertNotFound()->assertJsonPath('error.code', 'actor.not_found'); // wrong actor header
        $caseB = $this->postJson('/api/v1/verification-cases', ['role' => 'SERVICE_PROVIDER'], $this->h($b, $actorB, true))->json('id');
        $this->postJson("/api/v1/verification-cases/{$caseB}/documents", ['file_id' => $fileA->id, 'kind' => 'nic_front'], $this->h($b, $actorB, true))->assertNotFound();
        $this->postJson("/api/v1/verification-cases/{$caseA}/documents", ['file_id' => $this->file($b, $actorB)->id, 'kind' => 'other'], $this->h($b, $actorB, true))->assertNotFound();
        $this->getJson('/api/v1/verification-cases', ['X-Actor-Id' => $actorA])->assertUnauthorized();
    }

    public function test_role_and_file_rules(): void
    {
        [$user, $actorId] = $this->provider('+94700000704');
        $this->postJson('/api/v1/verification-cases', ['role' => 'CUSTOMER'], $this->h($user, $actorId, true))->assertStatus(422)->assertJsonPath('error.code', 'verification.role_not_verifiable');
        $this->postJson('/api/v1/verification-cases', ['role' => 'MATERIAL_SUPPLIER'], $this->h($user, $actorId, true))->assertStatus(409)->assertJsonPath('error.code', 'verification.role_not_active');
        $id = $this->postJson('/api/v1/verification-cases', ['role' => 'SERVICE_PROVIDER'], $this->h($user, $actorId, true))->json('id');
        $this->postJson("/api/v1/verification-cases/{$id}/documents", ['file_id' => $this->file($user, $actorId, StoredFile::INFECTED)->id, 'kind' => 'nic_front'], $this->h($user, $actorId, true))
            ->assertStatus(422)->assertJsonPath('error.code', 'verification.file_not_usable');
        $f = $this->file($user, $actorId);
        $this->postJson("/api/v1/verification-cases/{$id}/documents", ['file_id' => $f->id, 'kind' => 'nic_front'], $this->h($user, $actorId, true))->assertCreated();
        $this->postJson("/api/v1/verification-cases/{$id}/documents", ['file_id' => $f->id, 'kind' => 'nic_back'], $this->h($user, $actorId, true))->assertStatus(409)->assertJsonPath('error.code', 'verification.file_already_used');
        foreach (['si', 'ta'] as $loc) {
            $this->postJson('/api/v1/verification-cases', ['role' => 'CUSTOMER'], $this->h($user, $actorId, true) + ['Accept-Language' => $loc])
                ->assertJsonPath('error.message', __('errors.verification.role_not_verifiable', [], $loc));
        }
        // Suspended account: may read, may not change.
        $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $this->getJson("/api/v1/verification-cases/{$id}", $this->h($user, $actorId))->assertOk();
        $this->postJson("/api/v1/verification-cases/{$id}/submit", [], $this->h($user, $actorId, true))->assertForbidden();
    }

    public function test_staff_without_the_case_or_permission_cannot_act(): void
    {
        [$user, $actorId] = $this->provider('+94700000705');
        $id = $this->submitted($user, $actorId);
        $doc = VerificationCase::query()->find($id)->documents()->value('id');
        $v1 = $this->staff('v1@example.test', [StaffRole::Verifier]);
        $v2 = $this->staff('v2@example.test', [StaffRole::Verifier]);
        $support = $this->staff('support@example.test', [StaffRole::SupportAgent]);

        foreach (['/verification', "/verification/{$id}", "/verification/{$id}/documents/{$doc}"] as $path) {
            $this->asStaff($support)->get(self::ADMIN.$path)->assertForbidden();
        }
        $this->asStaff($support)->post(self::ADMIN."/verification/{$id}/take")->assertForbidden();
        $this->asStaff($v1)->post(self::ADMIN."/verification/{$id}/take");
        $this->asStaff($v2)->get(self::ADMIN."/verification/{$id}/documents/{$doc}")->assertForbidden();
        $this->asStaff($v2)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'approve', 'scope' => ['identity']])
            ->assertSessionHasErrors(['action' => __('errors.verification.not_your_case')]);
        $this->asStaff($v1, false)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'approve', 'scope' => ['identity']])->assertRedirect();
        $this->assertSame('under_review', VerificationCase::query()->find($id)->status); // step-up required

        // Unscanned evidence blocks approval.
        VerificationCase::query()->find($id)->documents()->first()->file->forceFill(['state' => StoredFile::QUARANTINED])->save();
        $this->asStaff($v1)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'approve', 'scope' => ['identity']])
            ->assertSessionHasErrors(['action' => __('errors.verification.documents_not_clean')]);
    }

    public function test_more_information_then_reject_keeps_the_role_pending(): void
    {
        [$user, $actorId] = $this->provider('+94700000706');
        $id = $this->submitted($user, $actorId);
        $v = $this->staff('v@example.test', [StaffRole::Verifier]);
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id}/take");
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'more_info', 'message' => 'Please add the back of your NIC'])
            ->assertSessionHas('status', __('admin.verification.decided_more_info'));
        $this->getJson("/api/v1/verification-cases/{$id}", $this->h($user, $actorId))->assertJsonPath('status', 'more_info')->assertJsonPath('message', 'Please add the back of your NIC');
        $this->postJson("/api/v1/verification-cases/{$id}/documents", ['file_id' => $this->file($user, $actorId)->id, 'kind' => 'nic_back'], $this->h($user, $actorId, true))->assertCreated();
        $this->postJson("/api/v1/verification-cases/{$id}/submit", [], $this->h($user, $actorId, true))->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('applicant_note', 'Welding since 2010');

        $this->asStaff($v)->post(self::ADMIN."/verification/{$id}/take");
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'reject'])->assertSessionHasErrors('message');
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'reject', 'message' => 'The name on the NIC does not match'])
            ->assertSessionHas('status', __('admin.verification.decided_reject'));
        $this->assertSame(ActorRole::STATUS_PENDING_VERIFICATION, ActorRole::query()->where('actor_id', $actorId)->where('role', 'SERVICE_PROVIDER')->value('status'));
        // A new case may be opened after a rejection.
        $this->postJson('/api/v1/verification-cases', ['role' => 'SERVICE_PROVIDER'], $this->h($user, $actorId, true))->assertCreated();
        foreach (['si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $this->asStaff($v)->get(self::ADMIN."/verification/{$id}?lang={$loc}")->assertOk()->assertSee(__('admin.verification.status_rejected'));
        }
    }

    public function test_suspension_and_expiry(): void
    {
        [$user, $actorId] = $this->provider('+94700000707');
        $id = $this->submitted($user, $actorId);
        $v = $this->staff('v@example.test', [StaffRole::Verifier]);
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id}/take");
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id}/decide", ['decision' => 'approve', 'scope' => ['identity', 'qualification']]);
        $this->assertSame('approved', VerificationCase::query()->find($id)->status);

        // Expiry: after the validity period the role needs re-verification and the public scope disappears.
        $this->travel(25)->months();
        $this->artisan('ironworks:verification-expiry')->assertSuccessful();
        $this->assertSame(ActorRole::STATUS_PENDING_VERIFICATION, ActorRole::query()->where('actor_id', $actorId)->where('role', 'SERVICE_PROVIDER')->value('status'));
        $role = collect($this->getJson('/api/v1/me', $this->as($user))->json('actors.0.roles'))->firstWhere('role', 'SERVICE_PROVIDER');
        $this->assertNull($role['verification_scope']);
        $this->assertDatabaseHas('audit_events', ['action' => 'verification.expired']);

        // Suspension of a fresh approval stops the role.
        $id2 = $this->submitted($user, $actorId);
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id2}/take");
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id2}/decide", ['decision' => 'approve', 'scope' => ['identity']]);
        $this->asStaff($v)->post(self::ADMIN."/verification/{$id2}/suspend", ['reason' => 'Customer reported a fake licence'])
            ->assertSessionHas('status', __('admin.verification.suspended'));
        $this->assertSame(ActorRole::STATUS_SUSPENDED, ActorRole::query()->where('actor_id', $actorId)->where('role', 'SERVICE_PROVIDER')->value('status'));
    }
}
