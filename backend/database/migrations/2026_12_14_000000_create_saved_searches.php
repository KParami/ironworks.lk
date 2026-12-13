<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Saved searches with alerts (IW-097, WH-04). Starts with industrial property; the module column allows more later. */
return new class extends Migration
{
    private const OLD_KINDS = "'new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message','lease_update','job_match','job_application','job_update','job_message','report_update'";

    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('actor_id');
            $table->uuid('created_by_user_id');
            $table->string('module', 16);
            $table->string('name', 60);
            $table->jsonb('filters');
            $table->boolean('alerts')->default(true);
            $table->timestamp('checked_at');
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamps();
            $table->foreign('actor_id')->references('id')->on('actors');
            $table->foreign('created_by_user_id')->references('id')->on('users');
            $table->index(['actor_id', 'module']);
            $table->index(['module', 'alerts', 'checked_at']);
        });
        DB::statement("ALTER TABLE saved_searches ADD CONSTRAINT saved_searches_module CHECK (module IN ('property'))");
        DB::statement("ALTER TABLE saved_searches ADD CONSTRAINT saved_searches_filters CHECK (jsonb_typeof(filters) = 'object')");
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement('ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('.self::OLD_KINDS.",'saved_search_match'))");
    }

    public function down(): void
    {
        DB::table('notifications')->where('kind', 'saved_search_match')->delete();
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement('ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('.self::OLD_KINDS.'))');
        Schema::dropIfExists('saved_searches');
    }
};
