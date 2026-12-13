<?php

namespace App\Console\Commands;

use App\Domain\Employment\Services\EmploymentService;
use App\Domain\Jobs\Services\RequestService;
use App\Domain\Labour\Services\LabourService;
use App\Domain\Materials\Services\MaterialService;
use App\Domain\Materials\Services\RfqService;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Property\Services\LeaseService;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Rentals\Services\RentalService;
use Illuminate\Console\Command;

class RequestsExpireCommand extends Command
{
    protected $signature = 'ironworks:requests-expire';

    protected $description = 'Close service requests whose quoting period ended, expire unanswered rental, material and labour requests, and delete read notifications older than 90 days';

    public function handle(RequestService $requests, RentalService $rentals, MaterialService $materials, LabourService $labour, PropertyService $property, LeaseService $leases, EmploymentService $jobs, RfqService $rfqs, NotificationService $notifications): int
    {
        $this->info('Expired requests: '.$requests->expire());
        $this->info('Expired rental bookings: '.$rentals->expire());
        $this->info('Expired material orders: '.$materials->expire());
        $this->info('Expired labour requests: '.$labour->expire());
        $this->info('Check-in locations deleted: '.$labour->purgeLocations());
        $p = $property->expire();
        $this->info("Property listings expired: {$p['expired']}, reminded: {$p['reminded']}; viewing proposals expired: {$p['viewings']}");
        $t = $leases->tick();
        $this->info("Leases started: {$t['activated']}; lease offers expired: {$t['expired_offers']}");
        $this->info('Vacancies expired: '.$jobs->expire());
        $this->info('Material quote requests closed: '.$rfqs->closeDue());
        $this->info('Old notifications deleted: '.$notifications->purge());

        return self::SUCCESS;
    }
}
