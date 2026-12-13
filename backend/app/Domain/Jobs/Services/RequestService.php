<?php

namespace App\Domain\Jobs\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Jobs\Models\Quote;
use App\Domain\Jobs\Models\QuoteMessage;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Providers\Services\DirectoryService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Services\SafetyService;
use App\Support\Api\DomainException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Service requests, quotes and the private conversation per quote (IW-032/037/040).
 *  - A customer describes a job (district + area name only; no exact address, no phone).
 *  - Listed providers whose services and districts match see it and send one quote each (they may revise it).
 *  - The customer compares quotes, talks to each provider privately, and accepts one; the others are declined.
 *  - Only the two sides of a quote can read its conversation — not other providers and not staff.
 */
class RequestService
{
    public const OPEN_DAYS = 14;

    public const MAX_OPEN_PER_PROFILE = 10;

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly DirectoryService $directory,
    ) {}

    // ------------------------------------------------------------ customer

    /** @param array<string, mixed> $data */
    public function create(User $user, Actor $actor, array $data): ServiceRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);
        $category = Category::query()->where('code', $data['category'])->where('level', 'leaf')->where('enabled', true)->where('module', 'service_request')->first()
            ?? throw new DomainException('requests.invalid_category', 422);
        if (! isset(SriLankaGeo::DISTRICTS[$data['district']])) {
            throw new DomainException('requests.invalid_district', 422);
        }
        $min = ($data['budget_min'] ?? null) === null ? null : Money::fromCents(Money::toCents((string) $data['budget_min']));
        $max = ($data['budget_max'] ?? null) === null ? null : Money::fromCents(Money::toCents((string) $data['budget_max']));
        if ($min !== null && $max !== null && Money::toCents($min) > Money::toCents($max)) {
            throw new DomainException('requests.invalid_budget', 422);
        }

        return DB::transaction(function () use ($user, $actor, $data, $category, $min, $max) {
            Actor::query()->whereKey($actor->id)->lockForUpdate()->first();
            $open = ServiceRequest::query()->where('customer_actor_id', $actor->id)->where('status', 'open')->count();
            if ($open >= self::MAX_OPEN_PER_PROFILE) {
                throw new DomainException('requests.too_many_open', 409);
            }
            $r = new ServiceRequest;
            $r->forceFill([
                'number' => 'REQ-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)),
                'customer_actor_id' => $actor->id, 'created_by_user_id' => $user->id, 'category_id' => $category->id,
                'title' => trim((string) $data['title']), 'description' => trim((string) $data['description']), 'source_locale' => $data['source_locale'] ?? app()->getLocale(),
                'district' => $data['district'], 'area' => ($a = trim((string) ($data['area'] ?? ''))) === '' ? null : $a,
                'scope' => $data['scope'] ?? 'both', 'timing' => $data['timing'] ?? 'flexible', 'budget_min' => $min, 'budget_max' => $max,
                'closes_at' => now()->addDays(self::OPEN_DAYS),
            ])->save();
            $this->audit->record('request.created', $user, $r, ['category' => $category->code, 'district' => $r->district]);
            // Tell every listed provider who offers this service in this district (not the customer themself).
            $providers = $this->directory->listed()->whereHas('services', fn ($q) => $q->where('category_id', $category->id))
                ->whereHas('areas', fn ($q) => $q->where('district', $r->district))->where('actor_id', '!=', $actor->id)->limit(500)->pluck('actor_id')->all();
            $this->notifications->notifyMany($providers, 'new_request', ['request_id' => $r->id, 'title' => mb_substr($r->title, 0, 80)]);

            return $r->load('category');
        });
    }

    /** @return Collection<int, ServiceRequest> */
    public function mine(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return ServiceRequest::query()->with('category')->withCount(['quotes as quote_count' => fn ($q) => $q->whereIn('status', ['active', 'accepted'])])
            ->where('customer_actor_id', $actor->id)->latest()->limit(100)->get();
    }

    public function ownRequest(User $user, Actor $actor, string $id): ServiceRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return ServiceRequest::query()->with(['category', 'quotes' => fn ($q) => $q->whereIn('status', ['active', 'accepted', 'declined'])->orderBy('amount')])
            ->where('customer_actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }

    public function cancel(User $user, Actor $actor, string $id): ServiceRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);

        return DB::transaction(function () use ($user, $actor, $id) {
            $r = ServiceRequest::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if (! in_array($r->status, ['open', 'closed'], true)) {
                throw new DomainException('requests.not_open', 409);
            }
            $r->forceFill(['status' => 'cancelled'])->save();
            $declined = Quote::query()->where('request_id', $r->id)->where('status', 'active')->pluck('provider_actor_id')->all();
            Quote::query()->where('request_id', $r->id)->where('status', 'active')->update(['status' => 'declined', 'updated_at' => now()]);
            $this->notifications->notifyMany($declined, 'quote_declined', ['request_id' => $r->id, 'title' => mb_substr($r->title, 0, 80)]);
            $this->audit->record('request.cancelled', $user, $r, []);

            return $r;
        });
    }

    /** Accept one quote: the request is awarded and every other active quote is declined, all in one step. */
    public function accept(User $user, Actor $actor, string $quoteId): Quote
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $quoteId) {
            $q = Quote::query()->find($quoteId) ?? throw new DomainException('not_found', 404);
            $r = ServiceRequest::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($q->request_id) ?? throw new DomainException('not_found', 404);
            $q = Quote::query()->lockForUpdate()->find($quoteId);
            if (! in_array($r->status, ['open', 'closed'], true)) {
                throw new DomainException('requests.not_open', 409);
            }
            if ($q->status !== 'active' || $q->valid_until->toDateString() < now('Asia/Colombo')->toDateString()) {
                throw new DomainException('quotes.not_acceptable', 409);
            }
            $q->forceFill(['status' => 'accepted'])->save();
            $declined = Quote::query()->where('request_id', $r->id)->where('id', '!=', $q->id)->where('status', 'active')->pluck('provider_actor_id')->all();
            Quote::query()->where('request_id', $r->id)->where('id', '!=', $q->id)->where('status', 'active')->update(['status' => 'declined', 'updated_at' => now()]);
            $label = ['request_id' => $r->id, 'title' => mb_substr($r->title, 0, 80)];
            $this->notifications->notify($q->provider_actor_id, 'quote_accepted', $label + ['quote_id' => $q->id]);
            $this->notifications->notifyMany($declined, 'quote_declined', $label);
            $r->forceFill(['status' => 'awarded', 'awarded_quote_id' => $q->id, 'awarded_at' => now()])->save();
            $this->audit->record('quote.accepted', $user, $q, ['request' => $r->number, 'version' => $q->version]);

            return $q;
        });
    }

    // ------------------------------------------------------------ provider

    /** Open requests a listed provider can quote on: their services and districts, not their own, not hidden. */
    public function feed(User $user, Actor $actor): Builder
    {
        $profile = $this->providerProfile($user, $actor, false);
        $cats = $profile->services()->pluck('category_id')->all();
        $districts = $profile->areas()->pluck('district')->all();

        return ServiceRequest::query()->with('category')->where('status', 'open')->whereNull('hidden_at')->where('closes_at', '>', now())
            ->whereIn('category_id', $cats)->whereIn('district', $districts)->where('customer_actor_id', '!=', $actor->id)->latest();
    }

    public function forProvider(User $user, Actor $actor, string $requestId): ServiceRequest
    {
        $r = ServiceRequest::query()->with('category')->find($requestId);
        $ownQuote = $r === null ? null : Quote::query()->where('request_id', $r->id)->where('provider_actor_id', $actor->id)->exists();
        if ($r === null || (! $ownQuote && ! (clone $this->feed($user, $actor))->whereKey($r->id)->exists())) {
            throw new DomainException('not_found', 404);
        }

        return $r;
    }

    /** @param array<string, mixed> $data */
    public function submitQuote(User $user, Actor $actor, string $requestId, array $data): Quote
    {
        $this->access->authorize($user, $actor, OrgAbility::SubmitQuotes);
        $this->providerProfile($user, $actor, true);
        if (($data['price_basis'] ?? '') === 'per_unit' && trim((string) ($data['unit'] ?? '')) === '') {
            throw new DomainException('quotes.unit_required', 422);
        }

        return DB::transaction(function () use ($user, $actor, $requestId, $data) {
            $r = ServiceRequest::query()->lockForUpdate()->find($requestId) ?? throw new DomainException('not_found', 404);
            if (! (clone $this->feed($user, $actor))->whereKey($r->id)->exists()) {
                throw new DomainException($r->customer_actor_id === $actor->id ? 'quotes.own_request' : 'not_found', $r->customer_actor_id === $actor->id ? 409 : 404);
            }
            SafetyService::guard($actor->id, $r->customer_actor_id);
            $q = Quote::query()->where('request_id', $r->id)->where('provider_actor_id', $actor->id)->lockForUpdate()->first();
            if ($q !== null && $q->status !== 'active') {
                throw new DomainException('quotes.not_editable', 409);
            }
            $q ??= new Quote;
            $q->forceFill([
                'request_id' => $r->id, 'provider_actor_id' => $actor->id, 'created_by_user_id' => $user->id,
                'version' => $q->exists ? $q->version + 1 : 1,
                'amount' => Money::fromCents(Money::toCents((string) $data['amount'])), 'price_basis' => $data['price_basis'],
                'unit' => $data['price_basis'] === 'per_unit' ? trim((string) $data['unit']) : null, 'includes' => $data['includes'] ?? 'both',
                'message' => trim((string) $data['message']), 'start_in_days' => $data['start_in_days'] ?? null, 'duration_days' => $data['duration_days'] ?? null,
                'valid_until' => now('Asia/Colombo')->addDays((int) ($data['valid_days'] ?? 14))->toDateString(),
            ])->save();
            $this->audit->record($q->version === 1 ? 'quote.submitted' : 'quote.revised', $user, $q, ['request' => $r->number, 'version' => $q->version]);
            $this->notifications->notify($r->customer_actor_id, 'new_quote', ['request_id' => $r->id, 'quote_id' => $q->id, 'title' => mb_substr($r->title, 0, 80), 'version' => $q->version]);

            return $q;
        });
    }

    public function withdraw(User $user, Actor $actor, string $quoteId): Quote
    {
        $this->access->authorize($user, $actor, OrgAbility::SubmitQuotes);
        $q = Quote::query()->where('provider_actor_id', $actor->id)->find($quoteId) ?? throw new DomainException('not_found', 404);
        if ($q->status !== 'active') {
            throw new DomainException('quotes.not_editable', 409);
        }
        $q->forceFill(['status' => 'withdrawn'])->save();
        $this->audit->record('quote.withdrawn', $user, $q, []);

        return $q;
    }

    /** @return Collection<int, Quote> */
    public function myQuotes(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return Quote::query()->with('request.category')->where('provider_actor_id', $actor->id)->latest('updated_at')->limit(100)->get();
    }

    // ------------------------------------------------------------ conversation (only the two sides)

    /** The quote, if this profile is one of its two sides. Staff and other providers never pass. */
    public function participantQuote(User $user, Actor $actor, string $quoteId): Quote
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $q = Quote::query()->with('request')->find($quoteId);
        if ($q === null || ($q->provider_actor_id !== $actor->id && $q->request->customer_actor_id !== $actor->id)) {
            throw new DomainException('not_found', 404);
        }

        return $q;
    }

    /** @return Collection<int, QuoteMessage> */
    public function messages(User $user, Actor $actor, string $quoteId, bool $markRead = true): Collection
    {
        $q = $this->participantQuote($user, $actor, $quoteId);
        if ($markRead) {
            QuoteMessage::query()->where('quote_id', $q->id)->where('sender_actor_id', '!=', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);
        }

        return QuoteMessage::query()->where('quote_id', $q->id)->orderBy('created_at')->limit(500)->get();
    }

    public function send(User $user, Actor $actor, string $quoteId, string $body): QuoteMessage
    {
        $q = $this->participantQuote($user, $actor, $quoteId);
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity);
        if (in_array($q->status, ['withdrawn', 'declined'], true) && $q->updated_at->lt(now()->subDays(30))) {
            throw new DomainException('messages.closed', 409);
        }
        SafetyService::guard($actor->id, $actor->id === $q->provider_actor_id ? $q->request->customer_actor_id : $q->provider_actor_id);
        $m = new QuoteMessage;
        $m->forceFill(['quote_id' => $q->id, 'sender_actor_id' => $actor->id, 'sender_user_id' => $user->id, 'body' => trim($body)])->save();
        $other = $actor->id === $q->provider_actor_id ? $q->request->customer_actor_id : $q->provider_actor_id;
        $this->notifications->notify($other, 'new_message', ['request_id' => $q->request_id, 'quote_id' => $q->id, 'title' => mb_substr($q->request->title, 0, 80)], 'q:'.$q->id);

        return $m;
    }

    // ------------------------------------------------------------ staff and housekeeping

    public function hide(StaffUser $staff, string $requestId, ?string $reason): ServiceRequest
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $r = ServiceRequest::query()->find($requestId) ?? throw new DomainException('not_found', 404);
        $hide = $reason !== null && trim($reason) !== '';
        $r->forceFill(['hidden_at' => $hide ? now() : null, 'hidden_reason' => $hide ? trim($reason) : null])->save();
        $this->audit->record($hide ? 'request.hidden' : 'request.unhidden', $staff, $r, []);

        return $r;
    }

    public function expire(): int
    {
        return ServiceRequest::query()->where('status', 'open')->where('closes_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
    }

    private function providerProfile(User $user, Actor $actor, bool $mutating): ProviderProfile
    {
        $this->access->authorize($user, $actor, $mutating ? OrgAbility::SubmitQuotes : OrgAbility::ViewActivity, $mutating);
        if (! $actor->hasActiveRole(Role::ServiceProvider)) {
            throw new DomainException('quotes.not_provider', 403);
        }

        return ProviderProfile::query()->where('actor_id', $actor->id)->whereNull('hidden_at')->first() ?? throw new DomainException('quotes.profile_needed', 409);
    }
}
