<?php

namespace App\Domain\Ads\Services;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use App\Domain\Audit\Services\AuditLog;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Files\Support\FilePurpose;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Advertising (IW-071, FR-ADS-01…08, REV3-02/03). A campaign goes live only after a publisher approved its content
 * AND either its invoice is paid and checked, or a finance approver (a different person) approved it as free.
 * Creatives are re-drawn by the server (no advertiser code or hidden content ever reaches people).
 */
class AdService
{
    public const EDITABLE = ['draft', 'rejected'];

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly BillingService $billing,
        private readonly ConfigService $config,
    ) {}

    public const OPEN = ['draft', 'submitted', 'rejected', 'awaiting_payment'];

    /** @return array{min_days: int, max_days: int, max_open_campaigns: int, discount_from_days: int, discount_percent: int, terms: array<string, string>} */
    public function rules(): array
    {
        $v = $this->config->effectiveValues();

        return ['min_days' => (int) $v['ads.min_days'], 'max_days' => max((int) $v['ads.min_days'], (int) $v['ads.max_days']), 'max_open_campaigns' => (int) $v['ads.max_open_campaigns'],
            'discount_from_days' => (int) $v['ads.discount_from_days'], 'discount_percent' => (int) $v['ads.discount_percent'], 'terms' => (array) $v['ads.terms']];
    }

    /**
     * Price for a number of days on whole cents: per day × days, minus the duration discount (rounded half up).
     *
     * @return array{gross: int, discount: int, net: int}
     */
    public static function price(int $perDayCents, int $days, int $fromDays, int $percent): array
    {
        $gross = $perDayCents * $days;
        $discount = ($fromDays > 0 && $percent > 0 && $days >= $fromDays) ? intdiv($gross * $percent + 50, 100) : 0;

        return ['gross' => $gross, 'discount' => $discount, 'net' => $gross - $discount];
    }

    // ------------------------------------------------------------ advertiser

    /** @param array<string, mixed> $data */
    public function save(User $user, Actor $actor, ?string $campaignId, array $data): AdCampaign
    {
        $this->access->authorize($user, $actor, OrgAbility::ManageBilling);
        $placement = AdPlacement::query()->where('code', $data['placement'] ?? '')->first();
        if ($placement === null || ! $placement->forSale()) {
            throw new DomainException('ads.placement_unavailable', 422);
        }
        $start = Carbon::createFromFormat('!Y-m-d', (string) $data['start_on'], 'Asia/Colombo');
        $end = Carbon::createFromFormat('!Y-m-d', (string) $data['end_on'], 'Asia/Colombo');
        $days = (int) $start->diffInDays($end) + 1;
        $rules = $this->rules();
        if ($start->toDateString() < now('Asia/Colombo')->toDateString() || $end->lt($start) || $days < $rules['min_days'] || $days > $rules['max_days']) {
            throw new DomainException('ads.invalid_dates', 422);
        }
        $districts = array_values(array_unique((array) ($data['districts'] ?? [])));
        if (array_diff($districts, array_keys(SriLankaGeo::DISTRICTS)) !== []) {
            throw new DomainException('ads.invalid_district', 422);
        }
        $headline = $this->localized((array) ($data['headline'] ?? []), 60);
        $body = $this->localized((array) ($data['body'] ?? []), 140, true);
        $link = $data['link_url'] ?? null;
        if ($link !== null && $link !== '' && (! filter_var($link, FILTER_VALIDATE_URL) || ! str_starts_with((string) $link, 'https://'))) {
            throw new DomainException('ads.invalid_link', 422);
        }
        $perDay = Money::toCents((string) $placement->price_per_day);
        $calc = self::price($perDay, $days, $rules['discount_from_days'], $rules['discount_percent']);
        $price = Money::fromCents($calc['net']);

        return DB::transaction(function () use ($user, $actor, $campaignId, $placement, $data, $start, $end, $districts, $headline, $body, $link, $price, $perDay, $calc, $rules) {
            if ($campaignId === null) {
                // Lock the profile row so two quick requests cannot both pass the open-campaign limit.
                Actor::query()->whereKey($actor->id)->lockForUpdate()->first();
                $open = AdCampaign::query()->where('actor_id', $actor->id)->where(fn ($q) => $q->whereIn('status', self::OPEN)
                    ->orWhere(fn ($w) => $w->where('status', 'paid')->where('end_on', '>=', now('Asia/Colombo')->toDateString())))->count();
                if ($open >= $rules['max_open_campaigns']) {
                    throw new DomainException('ads.too_many_open', 409);
                }
                $c = new AdCampaign;
                $c->forceFill(['number' => 'AD-'.now('Asia/Colombo')->format('Y').'-'.strtoupper(Str::random(6)), 'actor_id' => $actor->id]);
            } else {
                $c = AdCampaign::query()->where('actor_id', $actor->id)->lockForUpdate()->find($campaignId) ?? throw new DomainException('not_found', 404);
                if (! in_array($c->status, self::EDITABLE, true)) {
                    throw new DomainException('ads.not_editable', 409);
                }
            }
            $c->forceFill(['placement_id' => $placement->id, 'title' => trim((string) $data['title']), 'headline' => $headline, 'body' => $body,
                'link_url' => $link ?: null, 'districts' => $districts, 'start_on' => $start->toDateString(), 'end_on' => $end->toDateString(), 'price' => $price,
                'price_per_day' => Money::fromCents($perDay), 'discount' => Money::fromCents($calc['discount'])])->save();
            $this->audit->record($campaignId === null ? 'ad.created' : 'ad.updated', $user, $c, ['placement' => $placement->code, 'price' => $price]);

            return $c->fresh('placement');
        });
    }

    public function setCreative(User $user, Actor $actor, string $campaignId, string $fileId): AdCampaign
    {
        $this->access->authorize($user, $actor, OrgAbility::ManageBilling);

        return DB::transaction(function () use ($user, $actor, $campaignId, $fileId) {
            $c = $this->own($actor, $campaignId, true);
            $file = StoredFile::query()->where('id', $fileId)->where('owner_actor_id', $actor->id)->first() ?? throw new DomainException('not_found', 404);
            if ($file->purpose !== FilePurpose::AdCreative || ! in_array($file->state, [StoredFile::QUARANTINED, StoredFile::CLEAN], true)) {
                throw new DomainException('ads.creative_not_usable', 422);
            }
            $c->forceFill(['creative_file_id' => $file->id])->save();
            $this->audit->record('ad.creative_set', $user, $c, []);

            return $c->fresh('placement');
        });
    }

    public function submit(User $user, Actor $actor, string $campaignId): AdCampaign
    {
        $this->access->authorize($user, $actor, OrgAbility::ManageBilling);

        return DB::transaction(function () use ($user, $actor, $campaignId) {
            $c = $this->own($actor, $campaignId, true);
            if ($c->creative_file_id === null) {
                throw new DomainException('ads.creative_required', 422);
            }
            if ($c->start_on->toDateString() < now('Asia/Colombo')->toDateString()) {
                throw new DomainException('ads.invalid_dates', 422);
            }
            $c->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'message_to_advertiser' => null])->save();
            $this->audit->record('ad.submitted', $user, $c, []);

            return $c->fresh('placement');
        });
    }

    public function cancel(User $user, Actor $actor, string $campaignId): AdCampaign
    {
        $this->access->authorize($user, $actor, OrgAbility::ManageBilling);

        return DB::transaction(function () use ($user, $actor, $campaignId) {
            $c = AdCampaign::query()->where('actor_id', $actor->id)->lockForUpdate()->find($campaignId) ?? throw new DomainException('not_found', 404);
            if (! in_array($c->status, ['draft', 'submitted', 'rejected'], true)) {
                throw new DomainException('ads.not_cancellable', 409);
            }
            $c->forceFill(['status' => 'cancelled'])->save();
            $this->audit->record('ad.cancelled', $user, $c, []);

            return $c->fresh('placement');
        });
    }

    public function setPaused(User $user, Actor $actor, string $campaignId, bool $paused): AdCampaign
    {
        $this->access->authorize($user, $actor, OrgAbility::ManageBilling);
        $c = AdCampaign::query()->where('actor_id', $actor->id)->find($campaignId) ?? throw new DomainException('not_found', 404);
        if ($c->status !== 'paid' || in_array($c->displayStatus(), ['ended'], true)) {
            throw new DomainException('ads.not_running', 409);
        }
        if (! $paused && $c->staff_note !== null && str_starts_with((string) $c->staff_note, '[staff pause]')) {
            throw new DomainException('ads.staff_paused', 409); // only staff lift a staff pause
        }
        $c->forceFill(['paused' => $paused])->save();
        $this->audit->record($paused ? 'ad.paused' : 'ad.resumed', $user, $c, []);

        return $c->fresh('placement');
    }

    // ------------------------------------------------------------ staff

    /** Publisher approves the content. Paid campaigns get an invoice; "free" ones wait for a finance approver. */
    public function approve(StaffUser $staff, string $campaignId, bool $free, ?string $note): AdCampaign
    {
        $this->require($staff, StaffPermission::ContentPublish);

        return DB::transaction(function () use ($staff, $campaignId, $free, $note) {
            $c = AdCampaign::query()->with('placement')->lockForUpdate()->find($campaignId) ?? throw new DomainException('not_found', 404);
            if ($c->status !== 'submitted') {
                throw new DomainException('ads.not_submitted', 409);
            }
            $file = StoredFile::query()->find($c->creative_file_id);
            if ($file === null || $file->state !== StoredFile::CLEAN || $file->storage_key === null) {
                throw new DomainException('ads.creative_not_clean', 409);
            }
            // Inventory: never sell more overlapping campaigns than the placement has slots (row lock = no double sale).
            AdPlacement::query()->where('id', $c->placement_id)->lockForUpdate()->first();
            $overlap = AdCampaign::query()->where('placement_id', $c->placement_id)->whereIn('status', ['awaiting_payment', 'paid'])
                ->where('start_on', '<=', $c->end_on)->where('end_on', '>=', $c->start_on)->count();
            if ($overlap >= $c->placement->slots) {
                throw new DomainException('ads.sold_out', 409);
            }
            $key = $this->publishCreative($file, $c->placement);
            $c->forceFill(['status' => 'awaiting_payment', 'creative_key' => $key, 'approved_at' => now(), 'reviewed_by_staff_id' => $staff->id,
                'free' => $free, 'staff_note' => $note === null ? $c->staff_note : (trim($note) ?: $c->staff_note)])->save();
            if (! $free) {
                $days = (int) $c->start_on->diffInDays($c->end_on) + 1;
                $invoice = $this->billing->issue(null, $c->actor()->firstOrFail(), 'advertising', [[
                    'description' => "Advert {$c->number}: {$c->placement->label('en')}, {$c->start_on->toDateString()} – {$c->end_on->toDateString()}",
                    // Prices saved on the campaign, so the invoice matches what the advertiser saw.
                    'quantity' => $days, 'unit_price' => (string) ($c->price_per_day ?? $c->placement->price_per_day), 'discount' => (string) ($c->discount ?? '0'),
                ]], null, 'ad_campaign', $c->id);
                $c->forceFill(['invoice_id' => $invoice->id])->save();
            }
            $this->audit->record('ad.approved', $staff, $c, ['free' => $free, 'invoice' => $c->invoice_id]);

            return $c;
        });
    }

    public function approveFree(StaffUser $staff, string $campaignId): AdCampaign
    {
        $this->require($staff, StaffPermission::FinanceApprove);

        return DB::transaction(function () use ($staff, $campaignId) {
            $c = AdCampaign::query()->lockForUpdate()->find($campaignId) ?? throw new DomainException('not_found', 404);
            if ($c->status !== 'awaiting_payment' || ! $c->free) {
                throw new DomainException('ads.not_free_request', 409);
            }
            if ($c->reviewed_by_staff_id === $staff->id) {
                throw new DomainException('ads.same_person', 403);
            }
            $c->forceFill(['status' => 'paid', 'free_approved_by_staff_id' => $staff->id])->save();
            $this->audit->record('ad.free_approved', $staff, $c, []);

            return $c;
        });
    }

    public function reject(StaffUser $staff, string $campaignId, string $message): AdCampaign
    {
        $this->require($staff, StaffPermission::ContentPublish);

        return DB::transaction(function () use ($staff, $campaignId, $message) {
            $c = AdCampaign::query()->lockForUpdate()->find($campaignId) ?? throw new DomainException('not_found', 404);
            if ($c->status !== 'submitted') {
                throw new DomainException('ads.not_submitted', 409);
            }
            $c->forceFill(['status' => 'rejected', 'reviewed_by_staff_id' => $staff->id, 'message_to_advertiser' => trim($message)])->save();
            $this->audit->record('ad.rejected', $staff, $c, []);

            return $c;
        });
    }

    /** Emergency stop by staff (complaint, misleading content). Only staff can lift it. */
    public function staffPause(StaffUser $staff, string $campaignId, bool $paused, ?string $reason): AdCampaign
    {
        if (! $staff->hasPermission(StaffPermission::ContentPublish) && ! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $c = AdCampaign::query()->find($campaignId) ?? throw new DomainException('not_found', 404);
        if ($c->status !== 'paid') {
            throw new DomainException('ads.not_running', 409);
        }
        $c->forceFill(['paused' => $paused, 'staff_note' => $paused ? '[staff pause] '.trim((string) $reason) : null])->save();
        $this->audit->record($paused ? 'ad.staff_paused' : 'ad.staff_resumed', $staff, $c, []);

        return $c;
    }

    /** Called when an invoice is fully paid and checked (IW-074). */
    public function onInvoicePaid(Invoice $invoice): void
    {
        if ($invoice->source_type !== 'ad_campaign' || $invoice->source_id === null) {
            return;
        }
        $c = AdCampaign::query()->lockForUpdate()->find($invoice->source_id);
        if ($c !== null && $c->status === 'awaiting_payment' && ! $c->free) {
            $c->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
            $this->audit->record('ad.paid', null, $c, ['invoice' => $invoice->number]);
        }
    }

    // ------------------------------------------------------------ helpers

    /** Decode the advertiser image and re-draw it as a JPEG at the placement size (FR-ADS-08: nothing executable). */
    private function publishCreative(StoredFile $file, AdPlacement $placement): string
    {
        $disk = Storage::disk((string) config('ironworks.files.disk'));
        $src = @imagecreatefromstring((string) $disk->get((string) $file->storage_key));
        if ($src === false) {
            throw new DomainException('ads.creative_not_usable', 422);
        }
        $dst = imagecreatetruecolor($placement->image_width, $placement->image_height);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        // Fit inside the slot, keep proportions, centre.
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = min($placement->image_width / $sw, $placement->image_height / $sh);
        $w = (int) round($sw * $scale);
        $h = (int) round($sh * $scale);
        imagecopyresampled($dst, $src, intdiv($placement->image_width - $w, 2), intdiv($placement->image_height - $h, 2), 0, 0, $w, $h, $sw, $sh);
        ob_start();
        imagejpeg($dst, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        $key = 'ads/creatives/'.Str::uuid().'.jpg';
        $disk->put($key, $jpeg);

        return $key;
    }

    /** @return array<string, string> */
    private function localized(array $in, int $max, bool $optional = false): array
    {
        $out = [];
        foreach (['en', 'si', 'ta'] as $loc) {
            $v = trim((string) ($in[$loc] ?? ''));
            if (mb_strlen($v) > $max || preg_match('/[<>]/', $v) === 1) {
                throw new DomainException('ads.invalid_text', 422);
            }
            $out[$loc] = $v;
        }
        if (! $optional && implode('', $out) === '') {
            throw new DomainException('ads.invalid_text', 422);
        }

        return $out;
    }

    private function own(Actor $actor, string $id, bool $editable): AdCampaign
    {
        $c = AdCampaign::query()->where('actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
        if ($editable && ! in_array($c->status, self::EDITABLE, true)) {
            throw new DomainException('ads.not_editable', 409);
        }

        return $c;
    }

    private function require(StaffUser $staff, StaffPermission $p): void
    {
        if (! $staff->hasPermission($p)) {
            throw new DomainException('auth.forbidden', 403);
        }
    }
}
