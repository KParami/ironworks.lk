<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One-time set-up links for staff accounts added in the admin console (IW-138). Only a hash of the link is stored. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_invites', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('staff_user_id')->constrained('staff_users')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->timestampTz('expires_at');
            $t->timestampTz('used_at')->nullable();
            $t->foreignUuid('created_by_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $t->timestampsTz();
            $t->index(['staff_user_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invites');
    }
};
