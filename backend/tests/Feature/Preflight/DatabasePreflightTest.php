<?php

namespace Tests\Feature\Preflight;

use App\Support\Preflight\DatabasePreflight;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Proves the database supports what the design relies on (ADR-002, INT-02, INT-04).
 * Runs against PostgreSQL in CI and on the hosting preflight.
 */
class DatabasePreflightTest extends TestCase
{
    use DatabaseMigrations;

    public function test_all_database_preflight_checks_pass(): void
    {
        $failed = array_filter((new DatabasePreflight)->run(), fn ($r) => $r[1] !== true);

        $this->assertSame([], array_values($failed), 'Failed checks: '.json_encode(array_values($failed)));
    }

    public function test_a_second_connection_cannot_take_a_row_already_locked(): void
    {
        // Two real connections, like two people pressing "Accept" at the same moment (FR-BID-04).
        Schema::create('lock_probe', function ($t) {
            $t->uuid('id')->primary();
            $t->string('state');
        });
        DB::table('lock_probe')->insert(['id' => '0190f5d6-0000-7000-8000-000000000001', 'state' => 'open']);

        config(['database.connections.pgsql_second' => config('database.connections.'.config('database.default'))]);
        $first = DB::connection();
        $second = DB::connection('pgsql_second');

        $first->beginTransaction();
        $first->select('select id from lock_probe where id = ? for update', ['0190f5d6-0000-7000-8000-000000000001']);

        try {
            $second->select('select id from lock_probe where id = ? for update nowait', ['0190f5d6-0000-7000-8000-000000000001']);
            $this->fail('Second connection obtained a lock that was already held.');
        } catch (QueryException $e) {
            $this->assertSame('55P03', $e->getCode(), 'Expected lock_not_available (55P03)');
        } finally {
            $first->rollBack();
            DB::purge('pgsql_second');
            Schema::drop('lock_probe');
        }
    }

    public function test_exclusion_constraint_blocks_overlapping_bookings(): void
    {
        // The rule later used for leases, rentals and worker assignments (INT-04, WH-06).
        DB::statement('create table booking_probe (unit_id int not null, during tstzrange not null, exclude using gist (unit_id with =, during with &&))');

        try {
            DB::insert("insert into booking_probe values (1, tstzrange('2027-01-01', '2027-02-01'))");
            DB::insert("insert into booking_probe values (2, tstzrange('2027-01-15', '2027-02-15'))"); // other unit: fine

            $this->expectException(QueryException::class);
            DB::insert("insert into booking_probe values (1, tstzrange('2027-01-20', '2027-03-01'))"); // overlaps unit 1
        } finally {
            DB::statement('drop table if exists booking_probe');
        }
    }

    public function test_preflight_command_succeeds(): void
    {
        $this->artisan('ironworks:preflight')->assertSuccessful();
    }
}
