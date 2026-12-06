<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail with a hash chain (SEC-07, TRUST5-04, ADR-016).
 * The database itself refuses UPDATE, DELETE and TRUNCATE on this table.
 * Production: never roll this migration back — it would delete the evidence (runbook AUDIT_LOG.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('seq')->generatedAs()->always()->unique(); // order of the chain (DB-assigned)
            $table->timestampTz('occurred_at', 6);
            $table->string('actor_type', 16);
            $table->uuid('actor_id')->nullable();
            $table->string('action', 80);
            $table->string('subject_type', 40)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->char('prev_hash', 64);
            $table->char('hash', 64)->unique();
            $table->index(['actor_type', 'actor_id', 'occurred_at']);
            $table->index(['subject_type', 'subject_id', 'occurred_at']);
            $table->index(['action', 'occurred_at']);
        });
        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT audit_events_actor_type_check CHECK (actor_type IN ('user','staff','system'))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_events_block_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_events is append-only (% refused)', TG_OP USING ERRCODE = 'insufficient_privilege';
            END $$;
            CREATE TRIGGER audit_events_no_update_delete BEFORE UPDATE OR DELETE ON audit_events
                FOR EACH ROW EXECUTE FUNCTION audit_events_block_change();
            CREATE TRIGGER audit_events_no_truncate BEFORE TRUNCATE ON audit_events
                FOR EACH STATEMENT EXECUTE FUNCTION audit_events_block_change();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_truncate ON audit_events; DROP TRIGGER IF EXISTS audit_events_no_update_delete ON audit_events;');
        Schema::dropIfExists('audit_events');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_events_block_change();');
    }
};
