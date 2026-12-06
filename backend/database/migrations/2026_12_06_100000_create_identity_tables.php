<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One login, many identities and roles (BR-04, FR-ID-02..04, P3-01, INT-01, ER-01, ER-06).
 *
 * user ─1:1─ individual_profile
 * user ─N:M─ organization (via memberships with an org role)
 * actor = "who is acting": exactly one of (a person, an organization)
 * actor ─1:N─ actor_roles (CUSTOMER, SERVICE_PROVIDER, ...)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('individual_profiles', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->restrictOnDelete();
            $table->string('display_name', 80);
            $table->timestampsTz();
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('legal_name', 160);
            $table->string('trading_name', 160)->nullable();
            $table->string('business_type', 40);
            $table->text('br_number')->nullable();        // encrypted cast; private (FR-ID-06)
            $table->string('website', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });
        DB::statement("alter table organizations add constraint organizations_type_check check (business_type in ('sole_proprietor','partnership','private_company','public_company','other'))");
        DB::statement("alter table organizations add constraint organizations_status_check check (status in ('active','suspended','closed'))");

        Schema::create('memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('org_role', 30);
            $table->string('status', 20);
            $table->foreignUuid('invited_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'organization_id']);
            $table->index(['organization_id', 'status', 'org_role']);
        });
        DB::statement("alter table memberships add constraint memberships_role_check check (org_role in ('owner','manager','quotation_staff','supervisor','delivery_staff'))");
        DB::statement("alter table memberships add constraint memberships_status_check check (status in ('invited','active','revoked'))");

        Schema::create('actors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('owner_type', 20);
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->unique()->constrained('organizations')->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestampTz('suspended_at')->nullable();
            $table->timestampsTz();
        });
        // ER-01: exactly one owner, matching owner_type.
        DB::statement("alter table actors add constraint actors_single_owner_check check (
            (owner_type = 'individual' and user_id is not null and organization_id is null) or
            (owner_type = 'organization' and organization_id is not null and user_id is null))");
        DB::statement("alter table actors add constraint actors_status_check check (status in ('active','suspended'))");

        Schema::create('actor_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('role', 30);
            $table->string('status', 30);
            $table->timestampTz('activated_at')->nullable();
            $table->timestampsTz();
            $table->unique(['actor_id', 'role']);
        });
        DB::statement("alter table actor_roles add constraint actor_roles_role_check check (role in ('CUSTOMER','SERVICE_PROVIDER','TOOL_RENTAL_PROVIDER','LABOUR_PROVIDER','MATERIAL_SUPPLIER','PROPERTY_PROVIDER','ADVERTISER','EMPLOYER','WORKER'))");
        DB::statement("alter table actor_roles add constraint actor_roles_status_check check (status in ('active','pending_verification','suspended','deactivated'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('actor_roles');
        Schema::dropIfExists('actors');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('individual_profiles');
    }
};
