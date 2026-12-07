<?php

namespace App\Console\Commands;

use App\Domain\Content\Services\ContentDraftImporter;
use App\Domain\Staff\Models\StaffUser;
use App\Support\Api\DomainException;
use Illuminate\Console\Command;

class ContentDraftsCommand extends Command
{
    protected $signature = 'ironworks:content-drafts {--staff= : Email of the staff member recorded as the drafter (needs content.draft or content.publish)} {--replace-drafts : Replace existing unpublished drafts}';

    protected $description = 'Load the starter legal drafts (en/si/ta) and hidden help articles. Nothing is published: a different staff member must review and publish.';

    public function handle(ContentDraftImporter $importer): int
    {
        $staff = StaffUser::query()->where('email', strtolower((string) $this->option('staff')))->first();
        if ($staff === null) {
            $this->error('Give --staff=<email of an existing staff member>.');

            return self::FAILURE;
        }
        try {
            $r = $importer->import($staff, (bool) $this->option('replace-drafts'));
        } catch (DomainException $e) {
            $this->error("Refused: {$e->errorCode} (the staff member needs content.draft or content.publish)");

            return self::FAILURE;
        }
        $this->info('Legal drafts created: '.($r['created'] === [] ? 'none' : implode(', ', $r['created'])));
        if ($r['skipped'] !== []) {
            $this->line('Kept as they are (already published or a draft exists): '.implode(', ', $r['skipped']));
        }
        $this->info("Help articles added (hidden): {$r['help_created']}, already there: {$r['help_skipped']}");
        $this->warn('These are DRAFTS. Have a lawyer and native Sinhala/Tamil speakers review them before a second staff member publishes.');

        return self::SUCCESS;
    }
}
