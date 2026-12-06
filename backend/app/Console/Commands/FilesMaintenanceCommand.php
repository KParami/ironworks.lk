<?php

namespace App\Console\Commands;

use App\Domain\Files\Jobs\ScanFile;
use App\Domain\Files\Models\StoredFile;
use Illuminate\Console\Command;

/** Expires unused upload intents and re-queues quarantined files for scanning (e.g. after OD-12 adds a scanner). */
class FilesMaintenanceCommand extends Command
{
    protected $signature = 'ironworks:files-maintenance';

    protected $description = 'Expire unused upload intents and retry scanning of quarantined files';

    public function handle(): int
    {
        $expired = StoredFile::query()->where('state', StoredFile::PENDING)->where('upload_expires_at', '<', now())
            ->update(['state' => StoredFile::EXPIRED, 'updated_at' => now()]);
        $queued = 0;
        StoredFile::query()->where('state', StoredFile::QUARANTINED)->whereNotNull('storage_key')
            ->orderBy('created_at')->limit(500)->pluck('id')
            ->each(function (string $id) use (&$queued) {
                ScanFile::dispatch($id);
                $queued++;
            });
        $this->info("Expired intents: {$expired}. Quarantined files queued for scanning: {$queued}.");

        return self::SUCCESS;
    }
}
