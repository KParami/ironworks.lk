<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Account deletion window and legal holds (PRIV-03/04, OD-17 direction 2026-12-07). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('deletion_requested_at')->nullable();
            $table->timestampTz('deletion_due_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_deletion_dates CHECK (status <> 'deletion_pending' OR (deletion_requested_at IS NOT NULL AND deletion_due_at IS NOT NULL))");

        Schema::create('legal_holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('subject_type', 20);
            $table->uuid('subject_id');
            $table->text('reason');
            $table->date('review_by');
            $table->foreignUuid('created_by_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('released_at')->nullable();
            $table->foreignUuid('released_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->text('release_note')->nullable();
            $table->timestampsTz();
            $table->index(['subject_type', 'subject_id', 'released_at']);
        });
        DB::statement("ALTER TABLE legal_holds ADD CONSTRAINT legal_holds_subject_check CHECK (subject_type IN ('user','organization','file'))");
        DB::statement('ALTER TABLE legal_holds ADD CONSTRAINT legal_holds_release_complete CHECK ((released_at IS NULL) = (released_by_staff_id IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_holds');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_deletion_dates');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['deletion_requested_at', 'deletion_due_at', 'deleted_at']);
        });
    }
};
