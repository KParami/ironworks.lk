<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS and email as extra notification channels (IW-106). The owner chooses in Settings which kinds go by SMS or email;
 * each person can turn either off. Email is used only once verified by a link. Every SMS/email attempt is recorded
 * (no phone number, no address, no text) for the daily SMS limit and monitoring.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_sms')->default(true);
            $table->boolean('notify_email')->default(true);
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('pending_email', 190)->nullable();
            $table->char('email_token_hash', 64)->nullable()->unique();
            $table->timestampTz('email_token_expires_at')->nullable();
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_verified CHECK ((email IS NULL) = (email_verified_at IS NULL))');

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('notification_id')->constrained('notifications')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 5);
            $table->string('kind', 40);
            $table->string('status', 7);
            $table->string('reason', 40)->nullable();
            $table->timestampTz('created_at');
            $table->unique(['notification_id', 'user_id', 'channel']);
            $table->index(['channel', 'created_at']);
        });
        DB::statement("ALTER TABLE notification_deliveries ADD CONSTRAINT notification_deliveries_values CHECK (channel IN ('sms','email') AND status IN ('sent','failed','skipped'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_verified');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email_token_hash']);
            $table->dropColumn(['notify_sms', 'notify_email', 'email_verified_at', 'pending_email', 'email_token_hash', 'email_token_expires_at']);
        });
    }
};
