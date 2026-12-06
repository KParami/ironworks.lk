<?php

namespace Tests\Feature\Preflight;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression (owner's Windows QA, 2026-12-06): PostgreSQL installed on Windows defaults to the
 * local time zone. The app must still talk to the database in UTC (BR-05), or every stored
 * timestamp shifts by 5 h 30 min and OTPs, tokens and invitations expire too early.
 */
class DatabaseTimezoneTest extends TestCase
{
    public function test_connections_use_utc_even_when_the_database_default_is_sri_lanka_time(): void
    {
        $database = (string) config('database.connections.pgsql.database');
        config(['database.connections.tz_probe' => config('database.connections.pgsql')]);
        $admin = DB::connection('tz_probe');
        $admin->statement('ALTER DATABASE "'.str_replace('"', '""', $database)."\" SET timezone = 'Asia/Colombo'");

        try {
            DB::purge('tz_probe'); // new connection picks up the database default...
            $probe = DB::connection('tz_probe');
            $this->assertSame('UTC', strtoupper((string) $probe->selectOne('show timezone')->TimeZone));
            // ...and a naive timestamp written by Laravel is stored as the same UTC instant.
            $this->assertSame('2027-01-01 00:00:00+00', $probe->selectOne("select cast('2027-01-01 00:00:00' as timestamptz)::text as v")->v);
        } finally {
            DB::connection('tz_probe')->statement('ALTER DATABASE "'.str_replace('"', '""', $database).'" RESET timezone');
            DB::purge('tz_probe');
        }
    }
}
