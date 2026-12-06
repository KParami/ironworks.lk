<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Versioned settings (CFG-01, CFG-07, CFG3-01/04). Published versions are never edited; rollback = new version. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('version')->nullable()->unique(); // assigned at publish
            $table->unsignedSmallInteger('schema_version');
            $table->string('state', 16)->default('draft');
            $table->jsonb('values');
            $table->unsignedInteger('based_on_version')->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('created_by_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('change_request_id')->nullable()->constrained('staff_change_requests')->nullOnDelete();
            $table->timestampTz('effective_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->index(['state', 'effective_at']);
        });
        DB::statement("ALTER TABLE config_versions ADD CONSTRAINT config_versions_state_check CHECK (state IN ('draft','pending','published','rejected','discarded'))");
        DB::statement("ALTER TABLE config_versions ADD CONSTRAINT config_versions_published_complete CHECK (state <> 'published' OR (version IS NOT NULL AND published_at IS NOT NULL AND effective_at IS NOT NULL))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION config_versions_freeze_published() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.state = 'published' THEN
                    RAISE EXCEPTION 'published config versions are immutable' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END $$;
            CREATE TRIGGER config_versions_immutable BEFORE UPDATE OR DELETE ON config_versions
                FOR EACH ROW EXECUTE FUNCTION config_versions_freeze_published();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS config_versions_immutable ON config_versions;');
        Schema::dropIfExists('config_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS config_versions_freeze_published();');
    }
};
