<?php

namespace Tests\Feature\Reviews;

use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-041/IW-035 acceptance: reviews only after a real, completed job; notifications to the right people only. */
class ReviewsNotificationsTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function provider(string $phone, string $name, array $districts = ['LK-12']): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'SERVICE_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => $name, 'published' => true], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/services', ['services' => [['category' => 'C.12', 'price_basis' => 'quote_only']]], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => $districts], $this->h($u))->assertOk();

        return $u;
    }

    /** @return array{0: User, 1: User, 2: User, 3: string, 4: string, 5: string} customer, chosen, other, requestId, chosenQuote, otherQuote */
    private function awarded(): array
    {
        $c = $this->person('+94700001010');
        $a = $this->provider('+94700001011', 'Perera Steel');
        $b = $this->provider('+94700001012', 'Silva Gates');
        $far = $this->provider('+94700001013', 'Far Away', ['LK-41']);
        $id = $this->postJson('/api/v1/requests', ['category' => 'C.12', 'title' => 'Sliding gate please', 'description' => 'Need a sliding gate, 12 feet, black colour.',
            'district' => 'LK-12'], $this->h($c, true))->assertCreated()->json('id');
        // Matching providers were told; the far one was not.
        $this->getJson('/api/v1/notifications', $this->h($a))->assertJsonPath('unread', 1)->assertJsonPath('data.0.kind', 'new_request');
        $this->getJson('/api/v1/notifications', $this->h($far))->assertJsonPath('unread', 0);
        $q = fn (User $p, string $amt) => $this->putJson("/api/v1/requests/{$id}/quote", ['amount' => $amt, 'price_basis' => 'fixed', 'message' => 'All included, two coats.'], $this->h($p))->json('id');
        $qa = $q($a, '200000');
        $qb = $q($b, '210000');
        $this->postJson("/api/v1/quotes/{$qa}/accept", [], $this->h($c, true))->assertOk();

        return [$c, $a, $b, $id, $qa, $qb];
    }

    public function test_notifications_reach_the_right_people_with_no_private_data(): void
    {
        [$c, $a, $b, $id, $qa] = $this->awarded();
        $kinds = collect($this->getJson('/api/v1/notifications', $this->h($c))->json('data'))->pluck('kind')->all();
        $this->assertSame(['new_quote', 'new_quote'], $kinds);
        $this->assertSame('quote_accepted', $this->getJson('/api/v1/notifications', $this->h($a))->json('data.0.kind'));
        $this->assertSame('quote_declined', $this->getJson('/api/v1/notifications', $this->h($b))->json('data.0.kind'));

        // Messages: one unread notification per conversation, not one per message; no message text in it.
        $this->postJson("/api/v1/quotes/{$qa}/messages", ['body' => 'Secret gate code 1234'], $this->h($c))->assertCreated();
        $this->postJson("/api/v1/quotes/{$qa}/messages", ['body' => 'And another'], $this->h($c))->assertCreated();
        $this->assertSame(1, Notification::query()->where('actor_id', $a->personalActor->id)->where('kind', 'new_message')->count());
        $all = (string) json_encode(Notification::query()->pluck('data'));
        $this->assertStringNotContainsString('Secret gate code', $all);
        $this->assertStringNotContainsString('+9470000101', $all);

        // Read state; another profile's notification cannot be marked.
        $n = Notification::query()->where('actor_id', $a->personalActor->id)->first();
        $this->postJson("/api/v1/notifications/{$n->id}/read", [], $this->h($b))->assertNoContent();
        $this->assertNull($n->fresh()->read_at);
        $this->postJson('/api/v1/notifications/read-all', [], $this->h($a))->assertNoContent();
        $this->getJson('/api/v1/notifications', $this->h($a))->assertJsonPath('unread', 0);
        $this->getJson('/api/v1/notifications')->assertUnauthorized();

        Notification::query()->update(['created_at' => now()->subDays(91)]);
        $this->artisan('ironworks:requests-expire')->assertSuccessful();
        $this->assertSame(0, Notification::query()->whereNotNull('read_at')->count());
        $this->assertNotNull($id);
    }

    public function test_review_only_after_completion_by_the_customer_once_with_one_reply(): void
    {
        [$c, $a, $b, $id] = $this->awarded();
        $this->postJson("/api/v1/requests/{$id}/review", ['rating' => 5], $this->h($c))->assertStatus(409)->assertJsonPath('error.code', 'reviews.not_completed');
        $this->postJson("/api/v1/requests/{$id}/complete", [], $this->h($a))->assertNotFound(); // provider cannot complete it
        $this->postJson("/api/v1/requests/{$id}/complete", [], $this->h($c))->assertOk()->assertJsonPath('status', 'awarded');
        $this->postJson("/api/v1/requests/{$id}/review", ['rating' => 6], $this->h($c))->assertStatus(422);
        $this->postJson("/api/v1/requests/{$id}/review", ['rating' => 4, 'body' => 'Good work, a day late.'], $this->h($c))->assertCreated();
        $this->postJson("/api/v1/requests/{$id}/review", ['rating' => 1], $this->h($c))->assertStatus(409)->assertJsonPath('error.code', 'reviews.already_reviewed');
        $this->postJson("/api/v1/requests/{$id}/review", ['rating' => 1], $this->h($b))->assertNotFound(); // a rival cannot review
        $this->getJson("/api/v1/requests/{$id}", $this->h($c))->assertJsonPath('review.rating', 4);

        $mine = $this->getJson('/api/v1/me/reviews', $this->h($a))->assertOk()->assertJsonPath('summary.count', 1)->assertJsonPath('summary.average', '4.0');
        $rid = $mine->json('data.0.id');
        $this->postJson("/api/v1/reviews/{$rid}/reply", ['reply' => 'Sorry for the delay, thank you.'], $this->h($b))->assertNotFound();
        $this->postJson("/api/v1/reviews/{$rid}/reply", ['reply' => 'Sorry for the delay, thank you.'], $this->h($a))->assertOk();
        $this->postJson("/api/v1/reviews/{$rid}/reply", ['reply' => 'Again'], $this->h($a))->assertStatus(409);

        // Public: rating and review without the customer's identity.
        $pid = $this->getJson('/api/v1/providers?q=perera')->assertJsonPath('data.0.rating.count', 1)->json('data.0.id');
        $page = $this->getJson("/api/v1/providers/{$pid}")->assertJsonPath('reviews.0.body', 'Good work, a day late.')->assertJsonPath('reviews.0.reply', 'Sorry for the delay, thank you.');
        $this->assertStringNotContainsString($c->personalActor->id, (string) $page->getContent());
        $this->assertStringNotContainsString('+94700001010', (string) $page->getContent());
        $this->get("http://localhost/providers/{$pid}?lang=en")->assertSee('Good work, a day late.')->assertSee(__('site.reviews_note', [], 'en'));

        // A moderator hides an abusive review; it leaves the average.
        $s = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
        $this->get(self::ADMIN.'/reviews')->assertOk()->assertSee('Good work, a day late.');
        $this->post(self::ADMIN."/reviews/{$rid}/hide", ['hide' => '1', 'reason' => 'Personal data'])->assertSessionHas('status', __('admin.reviews.hidden'));
        $this->getJson("/api/v1/providers/{$pid}")->assertJsonPath('rating.count', 0)->assertJsonCount(0, 'reviews');
        $this->expectException(QueryException::class);
        DB::table('reviews')->where('id', $rid)->update(['rating' => 9]);
    }

    public function test_website_customer_completes_and_reviews(): void
    {
        config(['ironworks.otp.test_code' => '246810']);
        $a = $this->provider('+94700001014', 'Perera Steel');
        $site = 'http://localhost';
        $this->post($site.'/sign-in', ['phone' => '+94700001015']);
        $this->post($site.'/sign-in/code', ['code' => '246810']);
        $this->post($site.'/my-requests', ['category' => 'C.12', 'title' => 'Sliding gate please', 'description' => 'Need a sliding gate, 12 feet, black colour.', 'district' => 'LK-12', 'timing' => 'flexible']);
        $id = ServiceRequest::query()->sole()->id;
        $q = $this->putJson("/api/v1/requests/{$id}/quote", ['amount' => '1000', 'price_basis' => 'fixed', 'message' => 'All included, two coats.'], $this->h($a))->json('id');
        $this->post($site."/quotes/{$q}/accept");
        $this->post($site."/my-requests/{$id}/review", ['rating' => 5])->assertSessionHasErrors('form');
        $this->post($site."/my-requests/{$id}/complete")->assertSessionHas('status', __('site.job_completed'));
        $this->post($site."/my-requests/{$id}/review", ['rating' => 5, 'body' => 'Excellent'])->assertSessionHas('status', __('site.review_thanks'));
        $this->get($site."/my-requests/{$id}")->assertSee('Excellent');
    }
}
