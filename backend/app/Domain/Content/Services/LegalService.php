<?php

namespace App\Domain\Content\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Models\PolicyAcceptance;
use App\Domain\Content\Support\LegalPlaceholders;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Legal documents (IW-028, LEG-07). One staff member writes a draft; a different one publishes it. Published texts are
 * frozen (DB trigger). People accept the exact version and language they saw; a new version that needs acceptance
 * asks them again. The wording itself is the owner's and a lawyer's — the system never invents it.
 */
class LegalService
{
    public function __construct(private readonly AuditLog $audit, private readonly ConfigService $config) {}

    public function current(string $kind): ?LegalDocument
    {
        return LegalDocument::query()->where('kind', $kind)->where('status', 'published')->first();
    }

    /** @return Collection<int, LegalDocument> */
    public function allCurrent(): Collection
    {
        return LegalDocument::query()->where('status', 'published')->orderBy('kind')->get();
    }

    /** @param array{title: array<string, string>, body: array<string, string>, requires_acceptance: bool, change_note: ?string} $data */
    public function saveDraft(StaffUser $staff, string $kind, array $data): LegalDocument
    {
        if (! $staff->hasPermission(StaffPermission::ContentDraft) && ! $staff->hasPermission(StaffPermission::ContentPublish)) {
            throw new DomainException('auth.forbidden', 403);
        }
        if (! in_array($kind, LegalDocument::KINDS, true)) {
            throw new DomainException('not_found', 404);
        }

        return DB::transaction(function () use ($staff, $kind, $data) {
            $d = LegalDocument::query()->where('kind', $kind)->where('status', 'draft')->lockForUpdate()->first();
            if ($d === null) {
                $d = new LegalDocument;
                $d->forceFill(['kind' => $kind, 'version' => (int) LegalDocument::query()->where('kind', $kind)->max('version') + 1]);
            }
            $d->forceFill(['title' => $data['title'], 'body' => $data['body'],
                'requires_acceptance' => $data['requires_acceptance'] && ! in_array($kind, LegalDocument::TRANSACTIONAL, true),
                'change_note' => $data['change_note'], 'drafted_by_staff_id' => $staff->id])->save();
            $this->audit->record('legal.draft_saved', $staff, $d, ['kind' => $kind, 'version' => $d->version]);

            return $d;
        });
    }

    public function publish(StaffUser $staff, string $documentId): LegalDocument
    {
        if (! $staff->hasPermission(StaffPermission::ContentPublish)) {
            throw new DomainException('auth.forbidden', 403);
        }

        return DB::transaction(function () use ($staff, $documentId) {
            $d = LegalDocument::query()->lockForUpdate()->find($documentId) ?? throw new DomainException('not_found', 404);
            if ($d->status !== 'draft') {
                throw new DomainException('legal.not_draft', 409);
            }
            if ($d->drafted_by_staff_id === $staff->id) {
                throw new DomainException('legal.same_person', 403);
            }
            if (trim($d->title['en'] ?? '') === '' || trim($d->body['en'] ?? '') === '') {
                throw new DomainException('legal.english_required', 422);
            }
            // Placeholders such as {{company.legal_name}} are filled from approved Settings and frozen with this version.
            $used = LegalPlaceholders::used([...array_values($d->title), ...array_values($d->body)]);
            if (LegalPlaceholders::unknown($used) !== []) {
                throw new DomainException('legal.unknown_placeholder', 422);
            }
            $values = $this->config->effectiveValues();
            if (LegalPlaceholders::missing($used, $values) !== []) {
                throw new DomainException('legal.company_details_missing', 422);
            }
            $fill = fn (array $texts) => collect($texts)->map(fn ($t, $l) => LegalPlaceholders::fill((string) $t, (string) $l, $values))->all();
            LegalDocument::query()->where('kind', $d->kind)->where('status', 'published')->update(['status' => 'retired', 'updated_at' => now()]);
            $d->forceFill(['title' => $fill($d->title), 'body' => $fill($d->body), 'status' => 'published', 'published_at' => now(), 'published_by_staff_id' => $staff->id])->save();
            $this->audit->record('legal.published', $staff, $d, ['kind' => $d->kind, 'version' => $d->version]);

            return $d;
        });
    }

    /** Documents this person still has to accept (current versions marked "requires acceptance"). @return Collection<int, LegalDocument> */
    public function pending(User $user): Collection
    {
        $accepted = PolicyAcceptance::query()->where('user_id', $user->id)->pluck('document_id')->all();

        return LegalDocument::query()->where('status', 'published')->where('requires_acceptance', true)->whereNotIn('kind', LegalDocument::TRANSACTIONAL)->whereNotIn('id', $accepted)->orderBy('kind')->get();
    }

    public function accept(User $user, string $kind, int $version, string $locale, string $channel): PolicyAcceptance
    {
        $d = $this->current($kind);
        if ($d === null || $d->version !== $version) {
            throw new DomainException('legal.version_changed', 409); // they must see the current text first
        }
        $a = PolicyAcceptance::query()->firstOrNew(['user_id' => $user->id, 'document_id' => $d->id]);
        if (! $a->exists) {
            $a->forceFill(['kind' => $kind, 'version' => $version, 'locale' => $locale, 'channel' => $channel, 'accepted_at' => now()])->save();
            $this->audit->record('legal.accepted', $user, $d, ['kind' => $kind, 'version' => $version, 'locale' => $locale, 'channel' => $channel]);
        }

        return $a;
    }
}
