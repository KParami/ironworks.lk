<?php

namespace App\Console\Commands;

use App\Domain\Demo\DemoData;
use Illuminate\Console\Command;

/**
 * Loads demo content on a developer laptop (IW-112). Refuses on any server: production and staging never get demo data
 * (CLAUDE.md §5: no fake listings, users or activity in production).
 */
class DemoDataCommand extends Command
{
    protected $signature = 'ironworks:demo-data';

    protected $description = 'Laptop only: load demo sellers, services, materials, machines, warehouses, vacancies and workers';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Refusing: demo data is allowed only when APP_ENV is local (this is '.app()->environment().').');

            return self::FAILURE;
        }
        if (DemoData::alreadyLoaded()) {
            $this->info('Demo data is already loaded (account '.DemoData::FIRST_PHONE.' exists). Nothing changed.');

            return self::SUCCESS;
        }
        $demo = new DemoData;
        $demo->load();
        $this->info('Demo data loaded. Modules switched on for this laptop: '.implode(', ', DemoData::MODULES).'.');
        $this->table(['Phone (sign in with this)', 'Name', 'Role'], array_map(
            fn (array $a) => ['0'.substr($a['phone'], 3), $a['name'], $a['role']], $demo->accounts));
        $this->line('Sign-in code: the IRONWORKS_TEST_OTP value in backend/.env (fake SMS on this laptop).');

        return self::SUCCESS;
    }
}
