<?php

namespace App\Domain\Files\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Files\Jobs\ScanFile;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Files\Support\FileInspector;
use App\Domain\Files\Support\FilePurpose;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Support\Api\DomainException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Private files (SEC-05, ARC-04, TRUST5-04, ADR-007).
 * intent → signed upload → inspect/clean → quarantine → scan → clean → signed, user-bound download.
 * Nothing is downloadable until a scanner has said "clean"; with no scanner configured nothing ever is.
 */
class FileService
{
    public function __construct(
        private readonly ActorAccess $access,
        private readonly FileInspector $inspector,
        private readonly AuditLog $audit,
    ) {}

    /** @return array{file: StoredFile, upload_url: string, expires_at: Carbon} */
    public function createIntent(User $user, Actor $actor, FilePurpose $purpose, string $mime, int $size): array
    {
        $this->access->authorize($user, $actor, $purpose->ability());
        if (! in_array($mime, $purpose->allowedMimes(), true)) {
            throw new DomainException('file.type_not_allowed', 422);
        }
        if ($size < 1 || $size > $purpose->maxBytes()) {
            throw new DomainException('file.too_large', 422);
        }
        $key = 'upload-intents:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('ironworks.files.intents_per_user_per_hour'))) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 3600);

        $expires = now()->addMinutes((int) config('ironworks.files.upload_ttl_minutes'));
        $file = StoredFile::query()->create([
            'owner_actor_id' => $actor->id,
            'uploaded_by_user_id' => $user->id,
            'purpose' => $purpose,
            'mime' => $mime,
            'declared_size_bytes' => $size,
            'upload_expires_at' => $expires,
        ]);
        // Signed on path + query only (not the host), so the link works whichever address the app used
        // (emulator, LAN IP, proxy). Still bound to this user, this file and the expiry time.
        $url = url(URL::temporarySignedRoute('api.v1.files.content', $expires, ['fileId' => $file->id, 'u' => $user->id], absolute: false));

        return ['file' => $file->fresh(), 'upload_url' => $url, 'expires_at' => $expires];
    }

    public function receiveContent(User $user, StoredFile $file, string $bytes): StoredFile
    {
        if ($file->uploaded_by_user_id !== $user->id) {
            throw new DomainException('not_found', 404);
        }
        $actor = Actor::query()->findOrFail($file->owner_actor_id);
        $this->access->authorize($user, $actor, $file->purpose->ability());

        $claimed = DB::transaction(function () use ($file) {
            $row = StoredFile::query()->lockForUpdate()->findOrFail($file->id);
            if ($row->state !== StoredFile::PENDING) {
                throw new DomainException('file.already_uploaded', 409);
            }
            if ($row->upload_expires_at->isPast()) {
                $row->forceFill(['state' => StoredFile::EXPIRED])->save();
                throw new DomainException('file.intent_expired', 409);
            }
            // Claim the intent at once so a parallel second upload cannot race this one.
            $row->forceFill(['state' => StoredFile::QUARANTINED])->save();

            return $row;
        });

        $size = strlen($bytes);
        $result = match (true) {
            $size === 0 => ['ok' => false, 'reason' => 'file.empty'],
            $size > $claimed->declared_size_bytes || $size > $claimed->purpose->maxBytes() => ['ok' => false, 'reason' => 'file.too_large'],
            default => $this->inspector->inspect($bytes, $claimed->mime),
        };

        if (! $result['ok']) {
            $claimed->forceFill(['state' => StoredFile::REJECTED, 'rejection_reason' => $result['reason'], 'size_bytes' => $size])->save();
            $this->audit->record('file.rejected', $user, $claimed, ['reason' => $result['reason'], 'purpose' => $claimed->purpose->value]);

            return $claimed;
        }

        $clean = (string) $result['bytes'];
        $storageKey = 'quarantine/'.$claimed->id;
        Storage::disk((string) config('ironworks.files.disk'))->put($storageKey, $clean);
        $claimed->forceFill([
            'size_bytes' => strlen($clean),
            'sha256' => hash('sha256', $clean),
            'storage_key' => $storageKey,
            'metadata_stripped' => (bool) $result['stripped'],
        ])->save();
        $this->audit->record('file.uploaded', $user, $claimed, ['purpose' => $claimed->purpose->value, 'mime' => $claimed->mime, 'size_bytes' => strlen($clean)]);

        ScanFile::dispatch($claimed->id)->afterCommit();

        return $claimed->fresh();
    }

    public function show(User $user, Actor $actor, string $fileId): StoredFile
    {
        $file = StoredFile::query()->where('id', $fileId)->where('owner_actor_id', $actor->id)->first();
        if ($file === null || ! $this->access->can($user, $actor, $file->purpose->ability())) {
            throw new DomainException('not_found', 404); // never reveal other people's files
        }

        return $file;
    }

    /** @return array{url: string, expires_at: Carbon} */
    public function downloadUrl(User $user, Actor $actor, string $fileId): array
    {
        $file = $this->show($user, $actor, $fileId);
        if ($file->state !== StoredFile::CLEAN) {
            throw new DomainException('file.not_ready', 409);
        }
        $expires = now()->addSeconds((int) config('ironworks.files.download_ttl_seconds'));
        if ($file->purpose->isRestricted()) {
            $this->audit->record('file.download_link_issued', $user, $file, ['purpose' => $file->purpose->value]);
        }

        return [
            'url' => url(URL::temporarySignedRoute('api.v1.files.download', $expires, ['fileId' => $file->id, 'u' => $user->id], absolute: false)),
            'expires_at' => $expires,
        ];
    }

    /** Re-checks everything at download time: membership may have ended since the link was issued. */
    public function fileForDownload(User $user, string $fileId, string $boundUserId): StoredFile
    {
        $file = StoredFile::query()->find($fileId);
        $actor = $file !== null ? Actor::query()->find($file->owner_actor_id) : null;
        if ($file === null || $actor === null || ! hash_equals($boundUserId, $user->id)
            || ! $this->access->can($user, $actor, $file->purpose->ability())) {
            throw new DomainException('not_found', 404);
        }
        if ($file->state !== StoredFile::CLEAN || $file->storage_key === null) {
            throw new DomainException('file.not_ready', 409);
        }

        return $file;
    }
}
