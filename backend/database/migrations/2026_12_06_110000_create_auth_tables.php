<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-in with one-time codes and token sessions (FR-ID-01, FR-ID-07, SEC-01, SAFE3-01).
 * Codes and tokens are stored only as keyed hashes; the plain values never touch the database or logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('phone_hash', 64);
            $table->text('phone_e164');               // encrypted cast; needed to create the account after verification
            $table->string('purpose', 20);
            $table->char('code_hash', 64);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->char('ip_hash', 64)->nullable();
            $table->string('locale', 2)->default('en');
            $table->boolean('sms_sent')->default(false);
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampsTz();
            $table->index(['phone_hash', 'created_at']);
            $table->index('created_at');
        });
        DB::statement("alter table otp_challenges add constraint otp_purpose_check check (purpose in ('login'))");

        Schema::create('devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('platform', 10);
            $table->string('app_version', 30)->nullable();
            $table->string('locale', 2)->default('en');
            $table->text('push_token')->nullable();          // encrypted cast
            $table->char('push_token_hash', 64)->nullable()->unique();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("alter table devices add constraint devices_platform_check check (platform in ('android','ios','web'))");

        Schema::create('auth_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->char('ip_hash', 64)->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('revoke_reason', 30)->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'revoked_at']);
        });

        Schema::create('auth_access_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('auth_sessions')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at');
        });

        Schema::create('auth_refresh_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('auth_sessions')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->uuid('replaced_by_id')->nullable();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_refresh_tokens');
        Schema::dropIfExists('auth_access_tokens');
        Schema::dropIfExists('auth_sessions');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('otp_challenges');
    }
};
