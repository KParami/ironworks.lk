<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Verification cases and their private documents (FR-ID-05/06, TRUST5-01/04, PRIV-02). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('role', 40);
            $table->string('status', 20)->default('draft');
            $table->text('applicant_note')->nullable();
            $table->text('message_to_applicant')->nullable();
            $table->text('staff_note')->nullable();
            $table->jsonb('scope')->nullable();
            $table->foreignUuid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignUuid('decided_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'submitted_at']);
            $table->index(['actor_id', 'role']);
        });
        DB::statement("ALTER TABLE verification_cases ADD CONSTRAINT verification_cases_status_check CHECK (status IN ('draft','submitted','under_review','more_info','approved','rejected','suspended'))");
        DB::statement("ALTER TABLE verification_cases ADD CONSTRAINT verification_cases_review_assigned CHECK (status NOT IN ('under_review','approved','rejected','suspended') OR assigned_staff_id IS NOT NULL)");
        DB::statement("ALTER TABLE verification_cases ADD CONSTRAINT verification_cases_decided CHECK (status NOT IN ('approved','rejected') OR (decided_at IS NOT NULL AND decided_by_staff_id IS NOT NULL))");
        DB::statement("ALTER TABLE verification_cases ADD CONSTRAINT verification_cases_approved_scope CHECK (status <> 'approved' OR (scope IS NOT NULL AND expires_at IS NOT NULL))");
        // One case in progress per profile and role (double submit / race safe).
        DB::statement("CREATE UNIQUE INDEX verification_cases_one_open ON verification_cases (actor_id, role) WHERE status IN ('draft','submitted','under_review','more_info')");

        Schema::create('verification_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('case_id')->constrained('verification_cases')->cascadeOnDelete();
            $table->foreignUuid('file_id')->unique()->constrained('files')->restrictOnDelete();
            $table->string('kind', 30);
            $table->timestampTz('created_at');
        });
        DB::statement("ALTER TABLE verification_documents ADD CONSTRAINT verification_documents_kind_check CHECK (kind IN ('nic_front','nic_back','business_registration','authorization_letter','qualification','other'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_documents');
        Schema::dropIfExists('verification_cases');
    }
};
