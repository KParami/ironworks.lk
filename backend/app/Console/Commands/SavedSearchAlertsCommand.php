<?php

namespace App\Console\Commands;

use App\Domain\Property\Services\SavedSearchService;
use Illuminate\Console\Command;

/** Saved-search alerts (IW-097): new listings that match a person's saved property search. */
class SavedSearchAlertsCommand extends Command
{
    protected $signature = 'ironworks:saved-search-alerts';

    protected $description = 'Notify people about new listings matching their saved searches';

    public function handle(SavedSearchService $saved): int
    {
        $this->info('Saved-search alerts sent: '.$saved->alert());

        return self::SUCCESS;
    }
}
