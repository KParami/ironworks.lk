<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Advertising: placements, campaigns, approved creatives, de-duplicated daily stats (IW-071, FR-ADS-01…08). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('job_attachment','portfolio','verification_document','chat_attachment','avatar','support_attachment','payment_slip','ad_creative'))");

        Schema::create('ad_placements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->jsonb('name');
            $table->string('surface', 10);
            $table->unsignedSmallInteger('slots');
            $table->decimal('price_per_day', 14, 2)->nullable();
            $table->unsignedSmallInteger('image_width');
            $table->unsignedSmallInteger('image_height');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE ad_placements ADD CONSTRAINT ad_placements_surface CHECK (surface IN ('app','web','both'))");
        DB::statement('ALTER TABLE ad_placements ADD CONSTRAINT ad_placements_price CHECK (price_per_day IS NULL OR price_per_day >= 0)');

        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('placement_id')->constrained('ad_placements')->restrictOnDelete();
            $table->string('title', 120);
            $table->jsonb('headline');
            $table->jsonb('body');
            $table->string('link_url', 300)->nullable();
            $table->jsonb('districts');
            $table->date('start_on');
            $table->date('end_on');
            $table->decimal('price', 14, 2)->nullable();
            $table->string('status', 20)->default('draft');
            $table->boolean('paused')->default(false);
            $table->boolean('free')->default(false);
            $table->foreignUuid('creative_file_id')->nullable()->constrained('files')->restrictOnDelete();
            $table->string('creative_key', 200)->nullable();
            $table->foreignUuid('invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->foreignUuid('reviewed_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('free_approved_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->text('message_to_advertiser')->nullable();
            $table->text('staff_note')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['placement_id', 'status', 'start_on', 'end_on']);
            $table->index(['actor_id', 'created_at']);
        });
        DB::statement("ALTER TABLE ad_campaigns ADD CONSTRAINT ad_campaigns_status CHECK (status IN ('draft','submitted','awaiting_payment','paid','rejected','cancelled'))");
        DB::statement('ALTER TABLE ad_campaigns ADD CONSTRAINT ad_campaigns_dates CHECK (end_on >= start_on)');
        // Live only after approval AND (verified payment OR a free campaign approved by a second, finance person).
        DB::statement("ALTER TABLE ad_campaigns ADD CONSTRAINT ad_campaigns_paid CHECK (status <> 'paid' OR (approved_at IS NOT NULL AND creative_key IS NOT NULL AND (paid_at IS NOT NULL OR (free AND free_approved_by_staff_id IS NOT NULL AND free_approved_by_staff_id <> reviewed_by_staff_id))))");

        Schema::create('ad_daily_stats', function (Blueprint $table) {
            $table->foreignUuid('campaign_id')->constrained('ad_campaigns')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->primary(['campaign_id', 'day']);
        });
        // One counted impression/click per viewer per campaign per day (invalid traffic guard). Hashes only; kept 7 days.
        Schema::create('ad_event_keys', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->date('day');
            $table->index('day');
        });

        $now = now();
        foreach ([
            ['home_banner_app', 'App home banner', 'යෙදුම් මුල් පිටුවේ බැනරය', 'App முகப்பு பதாகை', 'app', 3, 1200, 400],
            ['home_banner_web', 'Website home banner', 'වෙබ් අඩවියේ මුල් පිටුවේ බැනරය', 'இணையதள முகப்பு பதாகை', 'web', 3, 1600, 400],
            ['featured_provider', 'Featured provider (app and website)', 'විශේෂිත සපයන්නා (app සහ වෙබ්)', 'சிறப்பு வழங்குநர் (app மற்றும் இணையதளம்)', 'both', 6, 800, 800],
        ] as [$code, $en, $si, $ta, $surface, $slots, $w, $h]) {
            // Prices are the owner's decision (OD-16): left empty, so nothing can be booked until staff set them.
            DB::table('ad_placements')->insert(['id' => (string) Str::uuid(), 'code' => $code, 'name' => json_encode(['en' => $en, 'si' => $si, 'ta' => $ta], JSON_UNESCAPED_UNICODE),
                'surface' => $surface, 'slots' => $slots, 'price_per_day' => null, 'image_width' => $w, 'image_height' => $h, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_event_keys');
        Schema::dropIfExists('ad_daily_stats');
        Schema::dropIfExists('ad_campaigns');
        Schema::dropIfExists('ad_placements');
        DB::statement("DELETE FROM files WHERE purpose = 'ad_creative'");
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('job_attachment','portfolio','verification_document','chat_attachment','avatar','support_attachment','payment_slip'))");
    }
};
