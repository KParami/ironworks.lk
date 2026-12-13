<?php

namespace App\Console\Commands;

use App\Domain\Jobs\Services\RequestService;
use App\Domain\Labour\Services\LabourService;
use App\Domain\Materials\Services\MaterialService;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Rentals\Services\RentalService;
use Illuminate\Console\Command;

class RequestsExpireCommand extends Command
{
    protected $signature = 'ironworks:requests-expire';

    protected $description = 'Close service requests whose quoting period ended, expire unanswered rental, material and labour requests, and delete read notifications older than 90 days';

    public function handle(RequestService $requests, RentalService $rentals, MaterialService $materials, LabourService $labour, PropertyService $property, NotificationService $notifications): int
    {
        $this->info('Expired requests: '.$requests->expire());
        $this->info('Expired rental bookings: '.$rentals->expire());
        $this->info('Expired material orders: '.$materials->expire());
        $this->info('Expired labour requests: '.$labour->expire());
        $p = $property->expire();
        $this->info("Property listings expired: {$p['expired']}, reminded: {$p['reminded']}; viewing proposals expired: {$p['viewings']}");
        $this->info('Old notifications deleted: '.$notifications->purge());

        return self::SUCCESS;
    }
}
