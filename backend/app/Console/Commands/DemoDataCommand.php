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
        $demo = new DemoData;
        if (DemoData::alreadyLoaded()) {
            $demo->addMissingExtras();
            $this->info('Demo data is already loaded (account '.DemoData::FIRST_PHONE.' exists). Added only what was missing (demo admin, demo adverts).');
            $this->admin($demo);

            return self::SUCCESS;
        }
        $demo->load();
        $this->info('Demo data loaded. Modules switched on for this laptop: '.implode(', ', DemoData::MODULES).'.');
        $this->table(['Phone (sign in with this)', 'Name', 'Role'], array_map(
            fn (array $a) => ['0'.substr($a['phone'], 3), $a['name'], $a['role']], $demo->accounts));
        $this->line('Sign-in code: the IRONWORKS_TEST_OTP value in backend/.env (fake SMS on this laptop).');
        $this->admin($demo);

        return self::SUCCESS;
    }

    private function admin(DemoData $demo): void
    {
        $this->newLine();
        if ($demo->adminPassword === null) {
            $this->line('Demo admin '.DemoData::ADMIN_EMAIL.' already exists (its password was shown when it was made).');

            return;
        }
        // Shown once, on this screen only: not saved to a file or a log. Laptop only (checked above).
        $this->warn('Admin console (laptop only): http://'.config('ironworks.hosts.admin').':8000');
        $this->line('  Email:    '.DemoData::ADMIN_EMAIL);
        $this->line('  Password: '.$demo->adminPassword);
        $this->line('  First sign-in: set up the authenticator app and keep the recovery codes. Write the password down now: it is not shown again.');
    }
}
