<?php

namespace App\Console\Commands;

use App\Domain\Jobs\Services\RequestService;
use App\Domain\Notifications\Services\NotificationService;
use Illuminate\Console\Command;

class RequestsExpireCommand extends Command
{
    protected $signature = 'ironworks:requests-expire';

    protected $description = 'Close service requests whose quoting period ended, and delete read notifications older than 90 days';

    public function handle(RequestService $requests, NotificationService $notifications): int
    {
        $this->info('Expired requests: '.$requests->expire());
        $this->info('Old notifications deleted: '.$notifications->purge());

        return self::SUCCESS;
    }
}
