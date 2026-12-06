<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Identity: people who sign in with their mobile number (FR-ID-01, DATA-01).
 *
 * Replaces Laravel's default email/password users table (nothing had been deployed — IW-010).
 * - phone_e164 is encrypted at rest (PRIV-02); lookups use phone_hash (keyed HMAC), so the
 *   database never needs the plain number to find a user.
 * - No password column: members of the public sign in with one-time codes (IW-011).
 *   Staff use a separate table and guard with MFA (IW-014).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('phone_e164');                 // encrypted cast
            $table->char('phone_hash', 64)->unique();   // HMAC-SHA256 hex
            $table->string('email')->nullable();
            $table->string('preferred_locale', 2)->default('en');
            $table->string('status', 20)->default('active');
            $table->timestampTz('suspended_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('alter table users alter column email type citext');
        DB::statement('create unique index users_email_unique on users (email) where email is not null');
        DB::statement("alter table users add constraint users_locale_check check (preferred_locale in ('en','si','ta'))");
        DB::statement("alter table users add constraint users_status_check check (status in ('active','suspended','deletion_pending','deleted'))");

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
