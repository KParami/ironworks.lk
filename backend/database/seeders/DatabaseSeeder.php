<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Local/staging seed data. Synthetic only (CLAUDE.md §5) — never real people, never in production.
 * Category, location and demo seeders are added by their tickets (IW-023, IW-024).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Refusing to seed demo data in production.');

            return;
        }
    }
}
