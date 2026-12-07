<?php

namespace App\Console\Commands;

use App\Domain\Ads\Services\AdDeliveryService;
use Illuminate\Console\Command;

class AdsMaintenanceCommand extends Command
{
    protected $signature = 'ironworks:ads-maintenance';

    protected $description = 'Delete advert de-duplication keys older than 7 days (privacy: no long-lived viewer keys)';

    public function handle(AdDeliveryService $delivery): int
    {
        $this->info('Deleted viewer keys: '.$delivery->purgeOldKeys());

        return self::SUCCESS;
    }
}
