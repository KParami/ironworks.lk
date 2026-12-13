<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily tamper check of the audit trail (SEC-07). Needs the host cron entry from IW-034 / docs/runbooks.
Schedule::command('ironworks:audit-verify')->dailyAt('20:45'); // 02:15 Asia/Colombo

// Expire unused upload intents and retry scanning quarantined files (IW-016).
Schedule::command('ironworks:files-maintenance')->hourly();

// Data retention (IW-018, OD-17 direction; provisional periods). 03:00 Asia/Colombo.
Schedule::command('ironworks:retention')->dailyAt('21:30');

// Verification approvals past their validity go back to pending (IW-017). 03:15 Asia/Colombo.
Schedule::command('ironworks:verification-expiry')->dailyAt('21:45');

// Close resolved support tickets after the reopen window (IW-043).
Schedule::command('ironworks:support-maintenance')->hourly();

// Delete advert viewer de-duplication keys after 7 days (IW-071). 03:30 Asia/Colombo.
Schedule::command('ironworks:ads-maintenance')->dailyAt('22:00');

// Requests stop taking quotes when their quoting period ends (IW-032).
Schedule::command('ironworks:requests-expire')->hourly();

// New listings matching saved property searches (IW-097), at most one alert a day per search.
Schedule::command('ironworks:saved-search-alerts')->hourlyAt(20);
