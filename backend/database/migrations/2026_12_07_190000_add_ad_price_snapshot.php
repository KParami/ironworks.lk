<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-071b: the price per day and the duration discount are copied onto the campaign when it is saved,
 * so the invoice matches what the advertiser saw even if staff change the price later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->decimal('price_per_day', 14, 2)->nullable();
            $table->decimal('discount', 14, 2)->default(0);
        });
        DB::statement('ALTER TABLE ad_campaigns ADD CONSTRAINT ad_campaigns_discount CHECK (discount >= 0)');
        // Staff can now add places in the admin: keep sizes and slots sane at the database too.
        DB::statement('ALTER TABLE ad_placements ADD CONSTRAINT ad_placements_size CHECK (image_width BETWEEN 100 AND 4000 AND image_height BETWEEN 100 AND 4000 AND slots BETWEEN 1 AND 20)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ad_placements DROP CONSTRAINT IF EXISTS ad_placements_size');
        DB::statement('ALTER TABLE ad_campaigns DROP CONSTRAINT IF EXISTS ad_campaigns_discount');
        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->dropColumn(['price_per_day', 'discount']);
        });
    }
};
