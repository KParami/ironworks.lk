<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL extensions used by later constraints and search (ADR-002):
 *  - btree_gist: EXCLUDE constraints that stop overlapping leases/rentals/worker bookings (INT-04)
 *  - pg_trgm:    fuzzy search for categories and providers (UX5-03)
 *  - citext:     case-insensitive emails
 *
 * On shared hosting the app user may lack permission to create extensions.
 * In that case ask the host (or the database owner) to run the three CREATE EXTENSION
 * statements once; this migration then succeeds because of IF NOT EXISTS.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('IRONWORKS.LK requires PostgreSQL (ADR-002). Set DB_CONNECTION=pgsql.');
        }

        foreach (['btree_gist', 'pg_trgm', 'citext'] as $extension) {
            DB::statement('CREATE EXTENSION IF NOT EXISTS '.$extension);
        }
    }

    public function down(): void
    {
        // Intentionally left in place: other database objects may depend on them,
        // and dropping extensions needs elevated rights. Nothing to undo safely.
    }
};
