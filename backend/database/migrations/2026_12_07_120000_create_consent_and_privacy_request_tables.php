<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purpose-specific consent history (append-only) and privacy requests (PRIV-01, PRIV-03, MOB-C03/C04, SAFE3-03).
 * Policy acceptance with policy version/locale is IW-028 (legal CMS), not here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('purpose', 40);
            $table->boolean('granted');
            $table->string('source', 10);
            $table->string('locale', 2);
            $table->timestampTz('created_at');
            $table->index(['user_id', 'purpose', 'created_at']);
        });
        DB::statement("ALTER TABLE consent_records ADD CONSTRAINT consent_records_purpose_check CHECK (purpose IN ('marketing_sms','marketing_push','marketing_email'))");
        DB::statement("ALTER TABLE consent_records ADD CONSTRAINT consent_records_source_check CHECK (source IN ('app','web'))");
        DB::statement("ALTER TABLE consent_records ADD CONSTRAINT consent_records_locale_check CHECK (locale IN ('en','si','ta'))");

        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('submitted');
            $table->text('details')->nullable();
            $table->timestampTz('due_at');
            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->text('outcome_note')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignUuid('closed_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'due_at']);
            $table->index(['user_id', 'created_at']);
        });
        DB::statement("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_type_check CHECK (type IN ('access','export','correction','objection','other'))");
        DB::statement("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_status_check CHECK (status IN ('submitted','in_progress','completed','rejected'))");
        DB::statement("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_assigned CHECK (status = 'submitted' OR assigned_staff_id IS NOT NULL)");
        DB::statement("ALTER TABLE privacy_requests ADD CONSTRAINT privacy_requests_closed CHECK ((status IN ('completed','rejected')) = (closed_at IS NOT NULL AND closed_by_staff_id IS NOT NULL AND outcome_note IS NOT NULL))");
        // One open request per type per person, enforced by the database (concurrent double-submit).
        DB::statement("CREATE UNIQUE INDEX privacy_requests_one_open ON privacy_requests (user_id, type) WHERE status IN ('submitted','in_progress')");
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('consent_records');
    }
};
