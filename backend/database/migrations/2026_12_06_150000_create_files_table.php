<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Private file metadata (SEC-05, ARC-04, ADR-007). Bytes live on a private disk, never in the database. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('mime', 32);
            $table->unsignedInteger('declared_size_bytes');
            $table->unsignedInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('state', 16)->default('pending_upload');
            $table->string('rejection_reason', 48)->nullable();
            $table->boolean('metadata_stripped')->default(false);
            $table->string('scan_engine', 32)->nullable();
            $table->timestampTz('scanned_at')->nullable();
            $table->string('storage_key', 200)->nullable(); // internal path on the private disk
            $table->timestampTz('upload_expires_at');
            $table->timestampsTz();
            $table->index(['owner_actor_id', 'purpose', 'created_at']);
            $table->index(['state', 'upload_expires_at']);
        });
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_state_check CHECK (state IN ('pending_upload','quarantined','clean','infected','rejected','expired'))");
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('job_attachment','portfolio','verification_document','chat_attachment','avatar'))");
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_mime_check CHECK (mime IN ('image/jpeg','image/png','image/webp','application/pdf'))");
        // Only scanned-clean files may be served; a clean file must have content and a hash.
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_clean_has_content CHECK (state <> 'clean' OR (storage_key IS NOT NULL AND sha256 IS NOT NULL AND scanned_at IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
