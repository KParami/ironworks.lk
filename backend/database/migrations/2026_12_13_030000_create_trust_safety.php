<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trust & safety part 1 (IW-095, TRUST5-05, FR-ID-07, QA-04): user reports on listings, posts, reviews and accounts, and
 * actor-to-actor blocks. A report never reaches the reported party; a block only stops new contact and messages.
 */
return new class extends Migration
{
    private const OLD_KINDS = "'new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message','lease_update','job_match','job_application','job_update','job_message'";

    public function up(): void
    {
        Schema::create('safety_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 16)->unique();
            $table->uuid('reporter_user_id');
            $table->uuid('reporter_actor_id');
            $table->string('target_type', 20);
            $table->uuid('target_id');
            $table->uuid('target_actor_id')->nullable();
            $table->string('reason', 16);
            $table->text('details')->nullable();
            $table->string('context', 80)->nullable();
            $table->boolean('urgent')->default(false);
            $table->string('status', 10)->default('open');
            $table->uuid('assigned_staff_id')->nullable();
            $table->string('outcome', 12)->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->foreign('reporter_user_id')->references('id')->on('users');
            $table->foreign('reporter_actor_id')->references('id')->on('actors');
            $table->foreign('target_actor_id')->references('id')->on('actors');
            $table->foreign('assigned_staff_id')->references('id')->on('staff_users');
            $table->index(['status', 'urgent', 'created_at']);
            $table->index(['target_actor_id', 'status']);
            $table->index(['reporter_actor_id', 'created_at']);
        });
        DB::statement("ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_target CHECK (target_type IN ('actor','rental_item','material_product','property_listing','job_vacancy','service_request','labour_request','review'))");
        DB::statement("ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_reason CHECK (reason IN ('scam','fee_request','fake','unsafe','abusive','discrimination','spam','wrong_info','other'))");
        DB::statement("ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_status CHECK (status IN ('open','reviewing','actioned','dismissed'))");
        DB::statement("ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_outcome CHECK ((status IN ('actioned','dismissed')) = (outcome IS NOT NULL AND resolved_at IS NOT NULL))");
        DB::statement('ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_outcome_value CHECK (outcome IS NULL OR outcome = status)');
        DB::statement('ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_details CHECK (details IS NULL OR length(details) <= 2000)');
        // One unresolved report per person and target; a new one is possible after the first is resolved.
        DB::statement("CREATE UNIQUE INDEX safety_reports_one_open ON safety_reports (reporter_actor_id, target_type, target_id) WHERE status IN ('open','reviewing')");

        Schema::create('actor_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('blocker_actor_id');
            $table->uuid('blocked_actor_id');
            $table->uuid('created_by_user_id');
            $table->timestamp('created_at');
            $table->foreign('blocker_actor_id')->references('id')->on('actors');
            $table->foreign('blocked_actor_id')->references('id')->on('actors');
            $table->foreign('created_by_user_id')->references('id')->on('users');
            $table->unique(['blocker_actor_id', 'blocked_actor_id']);
            $table->index('blocked_actor_id');
        });
        DB::statement('ALTER TABLE actor_blocks ADD CONSTRAINT actor_blocks_not_self CHECK (blocker_actor_id <> blocked_actor_id)');

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement('ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('.self::OLD_KINDS.",'report_update'))");
    }

    public function down(): void
    {
        DB::table('notifications')->where('kind', 'report_update')->delete();
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement('ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('.self::OLD_KINDS.'))');
        Schema::dropIfExists('actor_blocks');
        Schema::dropIfExists('safety_reports');
    }
};
