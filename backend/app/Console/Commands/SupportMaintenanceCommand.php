<?php

namespace App\Console\Commands;

use App\Domain\Support\Services\SupportService;
use Illuminate\Console\Command;

class SupportMaintenanceCommand extends Command
{
    protected $signature = 'ironworks:support-maintenance';

    protected $description = 'Close resolved support tickets after the reopen window';

    public function handle(SupportService $support): int
    {
        $this->info('Closed tickets: '.$support->closeResolved());

        return self::SUCCESS;
    }
}
