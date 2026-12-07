<?php

namespace App\Console\Commands;

use App\Domain\Jobs\Services\RequestService;
use Illuminate\Console\Command;

class RequestsExpireCommand extends Command
{
    protected $signature = 'ironworks:requests-expire';

    protected $description = 'Close service requests whose quoting period ended (status expired)';

    public function handle(RequestService $requests): int
    {
        $this->info('Expired requests: '.$requests->expire());

        return self::SUCCESS;
    }
}
