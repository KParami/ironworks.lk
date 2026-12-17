<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Staging runs cron every 15 minutes so the free database can sleep (IW-126, ADD-129). Every scheduled task must
 * therefore start on minute 0, 15, 30 or 45, otherwise it would never run there. Production runs cron every minute.
 */
class ScheduleGridTest extends TestCase
{
    public function test_every_scheduled_task_starts_on_a_quarter_hour(): void
    {
        $events = app(Schedule::class)->events();
        $this->assertNotEmpty($events);
        foreach ($events as $event) {
            $minute = explode(' ', $event->expression)[0];
            $this->assertContains($minute, ['0', '15', '30', '45'], "{$event->command} runs at minute {$minute}");
        }
    }
}
