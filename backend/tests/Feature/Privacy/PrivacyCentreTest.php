<?php

namespace Tests\Feature\Privacy;

use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Privacy\Models\ConsentRecord;
use App\Domain\Privacy\Models\PrivacyRequest;
use App\Domain\Privacy\Services\AccountDeletionService;
use App\Domain\Privacy\Services\ConsentService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-018b: purpose-specific marketing consent and the privacy request desk (PRIV-01, PRIV-03, MOB-C03/C04). */
class PrivacyCentreTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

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

    public function test_marketing_consent_is_off_by_default_history_is_kept_and_withdrawal_always_works(): void
    {
        $user = $this->person('+94700000601');
        $h = $this->as($user);
        $list = $this->getJson('/api/v1/me/consents', $h)->assertOk()->json('data');
        $this->assertSame(['marketing_sms', 'marketing_push', 'marketing_email'], array_column($list, 'purpose'));
        $this->assertSame([false, false, false], array_column($list, 'granted'));
        $this->assertFalse(app(ConsentService::class)->has($user, 'marketing_sms'));

        $this->putJson('/api/v1/me/consents/marketing_sms', ['granted' => true], $h)->assertOk()->assertJsonPath('granted', true);
        $this->putJson('/api/v1/me/consents/marketing_sms', ['granted' => true], $h)->assertOk(); // same value: no new record
        $this->assertSame(1, ConsentRecord::query()->count());
        $this->assertTrue(app(ConsentService::class)->has($user->fresh(), 'marketing_sms'));

        // Suspended: cannot opt in, can always opt out; senders treat a suspended account as no consent.
        $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $this->assertFalse(app(ConsentService::class)->has($user->fresh(), 'marketing_sms'));
        $this->putJson('/api/v1/me/consents/marketing_push', ['granted' => true], $h)->assertForbidden()->assertJsonPath('error.code', 'account.suspended');
        $this->putJson('/api/v1/me/consents/marketing_sms', ['granted' => false], $h)->assertOk()->assertJsonPath('granted', false);
        $this->assertSame([true, false], ConsentRecord::query()->orderBy('created_at')->orderBy('granted', 'desc')->pluck('granted')->all());
        $this->assertDatabaseHas('audit_events', ['action' => 'consent.withdrawn', 'actor_id' => $user->id]);

        $this->putJson('/api/v1/me/consents/sell_my_data', ['granted' => true], $h)->assertNotFound();
        $this->putJson('/api/v1/me/consents/marketing_sms', ['granted' => 'maybe'], $h)->assertStatus(422);
    }

    public function test_consent_and_requests_are_private_to_each_person(): void
    {
        $a = $this->person('+94700000602');
        $b = $this->person('+94700000603');
        $this->putJson('/api/v1/me/consents/marketing_email', ['granted' => true], $this->as($a))->assertOk();
        $this->assertSame([false, false, false], array_column($this->getJson('/api/v1/me/consents', $this->as($b))->json('data'), 'granted'));

        $id = $this->postJson('/api/v1/privacy-requests', ['type' => 'access'], $this->as($a, true))->assertCreated()->json('id');
        $this->getJson("/api/v1/privacy-requests/{$id}", $this->as($a))->assertOk()->assertJsonPath('type', 'access');
        $this->getJson("/api/v1/privacy-requests/{$id}", $this->as($b))->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/privacy-requests', $this->as($b))->json('data'));

        // No token, revoked session.
        $this->getJson('/api/v1/me/consents')->assertUnauthorized();
        $h = $this->as($b);
        AuthSession::query()->where('user_id', $b->id)->get()->each(fn (AuthSession $s) => app(TokenService::class)->revokeSession($s, 'user_revoked'));
        $this->getJson('/api/v1/privacy-requests', $h)->assertUnauthorized();
    }

    public function test_request_rules_identity_check_one_open_per_type_and_three_locales(): void
    {
        $user = $this->person('+94700000604');
        $this->postJson('/api/v1/privacy-requests', ['type' => 'correction', 'details' => 'short'], $this->as($user, true))
            ->assertStatus(422)->assertJsonPath('error.code', 'privacy.details_required');
        $this->postJson('/api/v1/privacy-requests', ['type' => 'deletion'], $this->as($user, true))->assertStatus(422);
        $res = $this->postJson('/api/v1/privacy-requests', ['type' => 'export', 'details' => '<script>x</script> please'], $this->as($user, true))
            ->assertCreated()->assertJsonPath('status', 'submitted');
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, strtotime((string) $res->json('due_at')), 5);
        foreach (['en', 'si', 'ta'] as $loc) {
            $this->postJson('/api/v1/privacy-requests', ['type' => 'export'], $this->as($user, true) + ['Accept-Language' => $loc])
                ->assertStatus(409)->assertJsonPath('error.code', 'privacy.request_open')->assertJsonPath('error.message', __('errors.privacy.request_open', [], $loc));
        }
        // Request text never goes into the audit log.
        $this->assertSame(0, DB::table('audit_events')->where('metadata', 'like', '%script%')->count());

        // Identity check: sign-in older than 30 minutes is refused.
        $pair = app(TokenService::class)->startSession($user, null, null);
        $this->travel(40)->minutes();
        $fresh = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $pair['refresh_token']])->assertOk()->json('access_token');
        $this->postJson('/api/v1/privacy-requests', ['type' => 'access'], ['Authorization' => 'Bearer '.$fresh, 'Idempotency-Key' => 'key-reauth-privacy-01'])
            ->assertForbidden()->assertJsonPath('error.code', 'auth.reauth_required');
    }

    public function test_same_idempotency_key_creates_one_request(): void
    {
        $user = $this->person('+94700000605');
        $h = $this->as($user) + ['Idempotency-Key' => 'privacy-key-'.Str::random(16)];
        $first = $this->postJson('/api/v1/privacy-requests', ['type' => 'objection'], $h)->assertCreated()->json('id');
        $second = $this->postJson('/api/v1/privacy-requests', ['type' => 'objection'], $h)->assertCreated()->json('id');
        $this->assertSame($first, $second);
        $this->assertSame(1, PrivacyRequest::query()->count());
    }

    public function test_privacy_officer_takes_and_answers_others_cannot(): void
    {
        $sec = $this->staff('sec@example.test', [StaffRole::SecurityAdmin]);
        $sec2 = $this->staff('sec2@example.test', [StaffRole::SecurityAdmin]);
        $support = $this->staff('support@example.test', [StaffRole::SupportAgent]);
        $user = $this->person('+94700000606');
        $id = $this->postJson('/api/v1/privacy-requests', ['type' => 'access', 'details' => '<b>my orders</b>'], $this->as($user, true))->json('id');

        $this->asStaff($support)->get(self::ADMIN.'/privacy/requests')->assertForbidden();
        $this->asStaff($support)->get(self::ADMIN."/privacy/requests/{$id}")->assertForbidden();
        $this->asStaff($support)->post(self::ADMIN."/privacy/requests/{$id}/take")->assertForbidden();

        $this->asStaff($sec)->get(self::ADMIN.'/privacy/requests')->assertOk()->assertSee(__('admin.privacy_requests.type_access'))->assertDontSee('my orders');
        $this->asStaff($sec)->get(self::ADMIN."/privacy/requests/{$id}")->assertOk()
            ->assertSee('&lt;b&gt;my orders&lt;/b&gt;', false)->assertDontSee('<b>my orders</b>', false)
            ->assertSee($user->maskedPhone())->assertDontSee('+94700000606');
        $this->asStaff($sec)->post(self::ADMIN."/privacy/requests/{$id}/take")->assertSessionHas('status', __('admin.privacy_requests.taken'));
        $this->asStaff($sec2)->post(self::ADMIN."/privacy/requests/{$id}/take")->assertSessionHasErrors(['action' => __('errors.privacy.not_open')]);
        $this->asStaff($sec2)->post(self::ADMIN."/privacy/requests/{$id}/close", ['outcome' => 'completed', 'note' => 'Sent your data by SMS link'])
            ->assertSessionHasErrors(['action' => __('errors.privacy.not_assigned')]);
        // Closing needs a fresh step-up.
        $this->asStaff($sec, false)->post(self::ADMIN."/privacy/requests/{$id}/close", ['outcome' => 'completed', 'note' => 'Your order history is attached'])->assertRedirect();
        $this->assertSame('in_progress', PrivacyRequest::query()->find($id)->status);

        $this->asStaff($sec)->post(self::ADMIN."/privacy/requests/{$id}/close", ['outcome' => 'completed', 'note' => 'Your order history is attached'])
            ->assertSessionHas('status', __('admin.privacy_requests.closed'));
        $this->getJson("/api/v1/privacy-requests/{$id}", $this->as($user))->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('outcome_note', 'Your order history is attached');
        foreach (['privacy_request.submitted', 'privacy_request.taken', 'privacy_request.completed'] as $a) {
            $this->assertDatabaseHas('audit_events', ['action' => $a]);
        }
        foreach (['si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $this->asStaff($sec)->get(self::ADMIN.'/privacy/requests?view=closed&lang='.$loc)->assertOk()->assertSee(__('admin.privacy_requests.type_access'));
        }
    }

    public function test_finalised_account_keeps_request_records_but_not_their_text(): void
    {
        $user = $this->person('+94700000607');
        $this->postJson('/api/v1/privacy-requests', ['type' => 'other', 'details' => 'My address is 12 Main Street'], $this->as($user, true))->assertCreated();
        $this->postJson('/api/v1/me/deletion', [], $this->as($user, true))->assertStatus(202);
        $this->travel(31)->days();
        app(AccountDeletionService::class)->finalize($user->fresh());
        $req = PrivacyRequest::query()->sole();
        $this->assertNull($req->details);
        $this->assertSame($user->id, $req->user_id);
    }
}
