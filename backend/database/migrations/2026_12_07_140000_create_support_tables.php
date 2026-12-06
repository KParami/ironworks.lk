<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Support tickets, conversation and attachments (FR-COM-08, BOP-03). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('job_attachment','portfolio','verification_document','chat_attachment','avatar','support_attachment'))");

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('mode', 10);
            $table->string('type', 20);
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open');
            $table->string('subject', 150);
            $table->string('related_reference', 60)->nullable();
            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->boolean('escalated')->default(false);
            $table->timestampTz('escalated_at')->nullable();
            $table->timestampTz('first_response_due_at');
            $table->timestampTz('resolution_due_at');
            $table->timestampTz('first_response_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->unsignedSmallInteger('reopen_count')->default(0);
            $table->unsignedSmallInteger('csat_score')->nullable();
            $table->text('csat_comment')->nullable();
            $table->timestampTz('last_activity_at');
            $table->timestampsTz();
            $table->index(['status', 'first_response_due_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['assigned_staff_id', 'status']);
        });
        // Owned by the table, so dropping the table (rollback, migrate:fresh) also drops the sequence.
        DB::statement('CREATE SEQUENCE IF NOT EXISTS support_ticket_number_seq OWNED BY support_tickets.reference');
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_mode_check CHECK (mode IN ('customer','provider'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_type_check CHECK (type IN ('account','verification','payments','marketplace','technical_problem','complaint','suggestion','other'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_priority_check CHECK (priority IN ('low','normal','high','urgent'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_status_check CHECK (status IN ('open','pending_user','resolved','closed'))");
        DB::statement('ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_csat_check CHECK (csat_score IS NULL OR csat_score BETWEEN 1 AND 5)');
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_resolved CHECK (status NOT IN ('resolved','closed') OR resolved_at IS NOT NULL)");

        Schema::create('support_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('author_type', 10);
            $table->foreignUuid('author_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('author_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->text('body');
            $table->boolean('internal')->default(false);
            $table->timestampTz('created_at');
            $table->index(['ticket_id', 'created_at']);
        });
        DB::statement("ALTER TABLE support_messages ADD CONSTRAINT support_messages_author CHECK ((author_type = 'user' AND author_user_id IS NOT NULL AND author_staff_id IS NULL) OR (author_type = 'staff' AND author_staff_id IS NOT NULL AND author_user_id IS NULL) OR (author_type = 'system' AND author_user_id IS NULL AND author_staff_id IS NULL))");
        // Internal notes come only from staff; people never write one.
        DB::statement("ALTER TABLE support_messages ADD CONSTRAINT support_messages_internal CHECK (NOT internal OR author_type = 'staff')");

        Schema::create('support_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('message_id')->constrained('support_messages')->cascadeOnDelete();
            $table->foreignUuid('file_id')->unique()->constrained('files')->restrictOnDelete();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        DB::statement('DROP SEQUENCE IF EXISTS support_ticket_number_seq');
        DB::statement("DELETE FROM files WHERE purpose = 'support_attachment'");
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('job_attachment','portfolio','verification_document','chat_attachment','avatar'))");
    }
};
