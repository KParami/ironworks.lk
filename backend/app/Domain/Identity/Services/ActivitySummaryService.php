<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\Actor;
use Illuminate\Support\Facades\DB;

/**
 * "At a glance" numbers for the app's Home (IW-148): what is still going on for the acting profile, as a customer.
 * Counts only the acting profile's own records; never another person's, never any detail beyond a number.
 */
class ActivitySummaryService
{
    /** Finished states: anything else is still going on. */
    private const DONE = ['completed', 'closed', 'cancelled', 'declined', 'expired', 'rejected', 'withdrawn', 'returned', 'delivered', 'ended', 'awarded', 'accepted'];

    /** @return array<string, int> */
    public function forActor(Actor $actor): array
    {
        $id = $actor->id;
        $openRequests = DB::table('service_requests')->where('customer_actor_id', $id)->where('status', 'open');

        return [
            'requests_open' => (clone $openRequests)->count(),
            'quotes_waiting' => DB::table('quotes')->where('status', 'active')->whereIn('request_id', (clone $openRequests)->select('id'))->count(),
            'orders_active' => DB::table('material_orders')->where('customer_actor_id', $id)->whereNotIn('status', array_diff(self::DONE, ['delivered']))->count(),
            'bookings_active' => DB::table('rental_bookings')->where('customer_actor_id', $id)->whereNotIn('status', self::DONE)->count(),
            'inquiries_open' => DB::table('property_inquiries')->where('seeker_actor_id', $id)->whereIn('status', ['open', 'answered', 'details_requested'])->count(),
            'labour_open' => DB::table('labour_requests')->where('customer_actor_id', $id)->where('status', 'open')->count(),
            'applications_active' => DB::table('job_applications')->where('worker_actor_id', $id)->whereNotIn('status', self::DONE)->count(),
            'unread' => DB::table('notifications')->where('actor_id', $id)->whereNull('read_at')->count(),
        ];
    }
}
