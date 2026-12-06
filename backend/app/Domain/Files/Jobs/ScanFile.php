<?php

namespace App\Domain\Files\Jobs;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Audit\Services\SecurityAlerts;
use App\Domain\Files\Models\StoredFile;
use App\Infrastructure\Scanning\MalwareScanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Scans a quarantined file. clean → moved to clean/ and released; infected → bytes deleted, alert;
 * scanner unavailable → stays quarantined (re-tried by `ironworks:files-rescan`). Fail closed.
 */
class ScanFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $fileId) {}

    public function handle(MalwareScanner $scanner, AuditLog $audit, SecurityAlerts $alerts): void
    {
        $disk = Storage::disk((string) config('ironworks.files.disk'));
        $file = StoredFile::query()->find($this->fileId);
        if ($file === null || $file->state !== StoredFile::QUARANTINED || $file->storage_key === null) {
            return;
        }

        $verdict = $scanner->scan($disk->path($file->storage_key));
        if ($verdict === MalwareScanner::UNAVAILABLE) {
            return; // stays in quarantine; never released without a verdict
        }

        DB::transaction(function () use ($file, $verdict, $scanner, $disk, $audit, $alerts) {
            /** @var StoredFile $row */
            $row = StoredFile::query()->lockForUpdate()->findOrFail($file->id);
            if ($row->state !== StoredFile::QUARANTINED || $row->storage_key === null) {
                return;
            }
            if ($verdict === MalwareScanner::CLEAN) {
                $cleanKey = 'clean/'.$row->id;
                $disk->move($row->storage_key, $cleanKey);
                $row->forceFill(['state' => StoredFile::CLEAN, 'storage_key' => $cleanKey, 'scan_engine' => $scanner->name(), 'scanned_at' => now()])->save();
                $audit->record('file.scanned_clean', null, $row, ['engine' => $scanner->name()]);

                return;
            }
            $disk->delete($row->storage_key);
            $row->forceFill(['state' => StoredFile::INFECTED, 'storage_key' => null, 'scan_engine' => $scanner->name(), 'scanned_at' => now()])->save();
            $audit->record('file.infected', null, $row, ['engine' => $scanner->name(), 'purpose' => $row->purpose->value]);
            $alerts->raise('infected_upload', ['file_id' => $row->id, 'owner_actor_id' => $row->owner_actor_id]);
        });
    }
}
