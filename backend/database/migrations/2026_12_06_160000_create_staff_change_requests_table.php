<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Maker-checker queue for sensitive admin changes (CFG3-04, CFG3-05, ADM-UI04). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_change_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 48);
            $table->jsonb('payload');
            $table->text('reason');
            $table->foreignUuid('maker_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('checker_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('target_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->string('state', 16)->default('pending');
            $table->text('decision_note')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['state', 'created_at']);
        });
        DB::statement("ALTER TABLE staff_change_requests ADD CONSTRAINT staff_change_requests_state_check CHECK (state IN ('pending','applied','rejected','cancelled'))");
        // No self-approval, even for super admin (CFG3-04): the database refuses it too.
        DB::statement('ALTER TABLE staff_change_requests ADD CONSTRAINT staff_change_requests_maker_not_checker CHECK (checker_staff_id IS NULL OR checker_staff_id <> maker_staff_id)');
        // Nobody approves a change about themselves (e.g. their own role grant).
        DB::statement('ALTER TABLE staff_change_requests ADD CONSTRAINT staff_change_requests_checker_not_target CHECK (checker_staff_id IS NULL OR target_staff_id IS NULL OR checker_staff_id <> target_staff_id)');
        DB::statement("ALTER TABLE staff_change_requests ADD CONSTRAINT staff_change_requests_decided CHECK ((state = 'pending') = (decided_at IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_change_requests');
    }
};
