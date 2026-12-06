<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff accounts for the admin console (SUR-03, SEC-01, CFG3-05; ADR-015).
 * Separate from `users`: a staff login never becomes an app/web login and vice versa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email'); // citext below: case-insensitive unique
            $table->string('name', 120);
            $table->string('password');
            $table->text('mfa_secret')->nullable();          // encrypted at rest (model cast)
            $table->timestampTz('mfa_confirmed_at')->nullable();
            $table->timestampTz('mfa_enrol_by')->nullable(); // enrolment deadline for new accounts
            $table->bigInteger('mfa_last_step')->nullable(); // last accepted TOTP step: blocks replay
            $table->string('status', 16)->default('active');
            $table->boolean('is_break_glass')->default(false);
            $table->unsignedSmallInteger('failed_logins')->default(0);
            $table->timestampTz('locked_until')->nullable();
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE staff_users ALTER COLUMN email TYPE citext');
        DB::statement('CREATE UNIQUE INDEX staff_users_email_unique ON staff_users (email)');
        DB::statement("ALTER TABLE staff_users ADD CONSTRAINT staff_users_status_check CHECK (status IN ('active','suspended','disabled'))");

        Schema::create('staff_recovery_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('staff_user_id')->constrained('staff_users')->cascadeOnDelete();
            $table->string('code_hash', 64); // HMAC-SHA256, never the code itself
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['staff_user_id', 'code_hash']);
        });

        Schema::create('staff_role_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('staff_user_id')->constrained('staff_users')->cascadeOnDelete();
            $table->string('role', 40);
            $table->foreignUuid('granted_by_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['staff_user_id', 'role']);
        });
        $roles = "'content_editor','publisher','verifier','moderator','support_agent','disputes_officer',"
            ."'finance_preparer','finance_approver','analyst','technical_operator','security_admin','super_admin'";
        DB::statement("ALTER TABLE staff_role_assignments ADD CONSTRAINT staff_role_assignments_role_check CHECK (role IN ($roles))");
        // Nobody grants a role to themselves (CFG3-05 "Grant self" is forbidden).
        DB::statement('ALTER TABLE staff_role_assignments ADD CONSTRAINT staff_role_assignments_no_self_grant CHECK (granted_by_staff_id IS NULL OR granted_by_staff_id <> staff_user_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_role_assignments');
        Schema::dropIfExists('staff_recovery_codes');
        Schema::dropIfExists('staff_users');
    }
};
