<?php

namespace App\Support\Preflight;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Database capability checks needed by the design (ADR-002, INT-02, INT-04).
 * Each result: [label, passed(bool), detail(string)].
 */
class DatabasePreflight
{
    /** @return list<array{0:string,1:bool,2:string}> */
    public function run(?ConnectionInterface $db = null): array
    {
        $db ??= DB::connection();
        $out = [];

        if ($db->getDriverName() !== 'pgsql') {
            return [['Database driver is PostgreSQL', false, $db->getDriverName()]];
        }
        $out[] = ['Database driver is PostgreSQL', true, 'pgsql'];

        $versionNum = (int) $db->selectOne('show server_version_num')->server_version_num;
        $major = intdiv($versionNum, 10000);
        $min = (int) config('ironworks.preflight.min_postgres_major', 15);
        $out[] = ["PostgreSQL major >= {$min}", $major >= $min, (string) $major];

        $installed = collect($db->select('select extname from pg_extension'))->pluck('extname')->all();
        $available = collect($db->select('select name from pg_available_extensions'))->pluck('name')->all();
        foreach (config('ironworks.preflight.required_extensions', []) as $ext) {
            $state = in_array($ext, $installed, true) ? 'installed' : (in_array($ext, $available, true) ? 'available, not installed' : 'not available');
            // Available but not installed yet is fine before the first migration: migrations install it (IW-008).
            $out[] = ["Extension {$ext}", $state === 'installed' ? true : ($state === 'not available' ? false : null), $state === 'available, not installed' ? 'available - migrations will install it' : $state];
        }

        $out[] = $this->check('Session time zone is UTC', function () use ($db) {
            $tz = $db->selectOne('show timezone')->TimeZone ?? $db->selectOne('show timezone')->timezone ?? '';

            return [in_array(strtoupper((string) $tz), ['UTC', 'ETC/UTC'], true), (string) $tz];
        });

        $out[] = $this->check('Exact decimal money round trip', function () use ($db) {
            $v = $db->selectOne("select (cast('150000.10' as numeric(14,2)) + cast('0.20' as numeric(14,2)))::text as v")->v;

            return [$v === '150000.30', $v];
        });

        $out[] = $this->check('Transactions roll back', function () use ($db) {
            $db->beginTransaction();
            try {
                $db->statement('create temporary table preflight_probe (id int primary key) on commit drop');
                $db->insert('insert into preflight_probe (id) values (1)');
                $count = (int) $db->selectOne('select count(*) as c from preflight_probe')->c;
            } finally {
                $db->rollBack();
            }

            return [$count === 1, 'insert visible inside transaction, discarded after rollback'];
        });

        $out[] = $this->check('Row locks (SELECT ... FOR UPDATE)', function () use ($db) {
            $db->beginTransaction();
            try {
                $db->statement('create temporary table preflight_lock_probe (id int primary key) on commit drop');
                $db->insert('insert into preflight_lock_probe (id) values (1)');
                $row = $db->selectOne('select id from preflight_lock_probe where id = 1 for update');
            } finally {
                $db->rollBack();
            }

            return [(int) $row->id === 1, 'supported'];
        });

        return $out;
    }

    /** @param callable():array{0:bool,1:string} $fn */
    private function check(string $label, callable $fn): array
    {
        try {
            [$ok, $detail] = $fn();

            return [$label, $ok, $detail];
        } catch (Throwable $e) {
            return [$label, false, class_basename($e)];
        }
    }
}
