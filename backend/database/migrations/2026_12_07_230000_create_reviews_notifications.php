<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-041 (FR-TRU-01/02): one review per completed, awarded job — only the customer who accepted the quote can write it,
 * the provider may reply once, staff may hide with a reason. IW-035 (FR-COM-05…07): in-app notification centre;
 * notification data holds IDs and short labels only (no phone, address or message text).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', fn (Blueprint $t) => $t->timestamp('completed_at')->nullable());
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_completed CHECK (completed_at IS NULL OR status = 'awarded')");

        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('quote_id')->unique()->constrained('quotes')->restrictOnDelete();
            $table->foreignUuid('request_id')->constrained('service_requests')->restrictOnDelete();
            $table->foreignUuid('provider_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('customer_actor_id')->constrained('actors')->restrictOnDelete();
            $table->unsignedSmallInteger('rating');
            $table->text('body')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 300)->nullable();
            $table->timestamps();
            $table->index(['provider_actor_id', 'created_at']);
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating CHECK (rating BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_lengths CHECK ((body IS NULL OR length(body) <= 1000) AND (reply IS NULL OR length(reply) <= 1000))');
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_reply CHECK ((reply IS NULL) = (replied_at IS NULL))');
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_hidden CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL))');
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_not_self CHECK (provider_actor_id <> customer_actor_id)');

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('actors')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->jsonb('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at', 6); // microseconds: newest first even within one second
            $table->index(['actor_id', 'created_at']);
        });
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('reviews');
        DB::statement('ALTER TABLE service_requests DROP CONSTRAINT IF EXISTS service_requests_completed');
        Schema::table('service_requests', fn (Blueprint $t) => $t->dropColumn('completed_at'));
    }
};
