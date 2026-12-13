<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Industrial property listings, part 1 (IW-080/081; WH-01…05, WH-07/08).
 * - property_listings: RENT/LEASE of warehouse, factory, yard… (J.xx). Exact address and exact map point are private
 *   (encrypted columns); the public point is stored separately, already coarsened. Moderation status and occupancy are
 *   independent. Listings must be reconfirmed periodically or they expire.
 * - property_inquiries: seeker → listing (purpose, area, move-in, duration, budget, intended use); one open per seeker+listing.
 * - property_viewings: proposed/confirmed visits; confirmed visits of an exclusive listing cannot overlap (EXCLUDE).
 * - property_messages, property_favorites.
 * Lease offers/leases (WH-06) are a later ticket (IW-090, needs counsel).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('property_listings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('category_id')->constrained('categories')->restrictOnDelete();
            $table->boolean('for_rent')->default(true);
            $table->boolean('for_lease')->default(false);
            $table->string('lister', 10)->default('owner'); // owner | agent
            $table->string('title', 120);
            $table->text('description');
            $table->string('source_locale', 2);
            $table->string('district', 5);
            $table->string('town', 60);
            $table->decimal('public_lat', 8, 5)->nullable();   // coarsened, safe to publish
            $table->decimal('public_lng', 8, 5)->nullable();
            $table->text('exact_address')->nullable();         // encrypted
            $table->text('exact_point')->nullable();           // encrypted "lat,lng"
            $table->decimal('floor_area', 12, 2);
            $table->string('area_unit', 4)->default('sqft');
            $table->decimal('land_area', 12, 2)->nullable();
            $table->string('land_unit', 7)->nullable();
            $table->decimal('clear_height_m', 5, 2)->nullable();
            $table->decimal('road_width_ft', 5, 1)->nullable();
            $table->boolean('truck_access')->default(false);
            $table->unsignedSmallInteger('loading_docks')->default(0);
            $table->string('floor_capacity', 120)->nullable();  // owner-declared
            $table->boolean('three_phase')->default(false);
            $table->unsignedSmallInteger('power_kva')->nullable();
            $table->boolean('water')->default(false);
            $table->boolean('security')->default(false);
            $table->string('fire_safety', 300)->nullable();
            $table->unsignedSmallInteger('parking')->default(0);
            $table->boolean('office')->default(false);
            $table->unsignedSmallInteger('toilets')->default(0);
            $table->string('condition', 10)->default('good');
            $table->string('permitted_uses', 500)->nullable();
            $table->string('accessibility', 300)->nullable();
            $table->jsonb('attributes')->default('{}');
            $table->date('available_from');
            $table->boolean('exclusive_viewings')->default(true);
            // Pricing (WH-03). Unknown costs stay NULL and are shown as "ask"; nothing is invented.
            $table->string('price_period', 10);                 // day | month | year | negotiable
            $table->decimal('rent', 14, 2)->nullable();
            $table->decimal('deposit', 14, 2)->nullable();
            $table->decimal('advance', 14, 2)->nullable();
            $table->decimal('service_charge', 14, 2)->nullable();
            $table->string('utilities', 300)->nullable();
            $table->string('taxes_note', 300)->nullable();
            $table->unsignedSmallInteger('min_lease_months')->nullable();
            $table->unsignedSmallInteger('notice_days')->nullable();
            $table->string('renewal_terms', 500)->nullable();
            // Moderation (WH-03) and occupancy are independent.
            $table->string('status', 20)->default('draft');
            $table->string('occupancy', 20)->default('available');
            $table->string('staff_note', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();      // last availability reconfirmation
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'district', 'category_id']);
            $table->index('actor_id');
        });
        DB::statement('ALTER TABLE property_listings ADD CONSTRAINT property_listings_purpose CHECK (for_rent OR for_lease)');
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_lister CHECK (lister IN ('owner','agent'))");
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_district CHECK (district ~ '^LK-[0-9]{2}$')");
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_locale CHECK (source_locale IN ('en','si','ta'))");
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_units CHECK (area_unit IN ('sqft','sqm') AND (land_unit IS NULL OR land_unit IN ('perches','acres','sqm')) AND floor_area > 0 AND (land_area IS NULL OR land_area > 0))");
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_condition CHECK (condition IN ('new','good','fair','needs_work'))");
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_price CHECK (price_period IN ('day','month','year','negotiable') AND ((price_period = 'negotiable') OR (rent IS NOT NULL AND rent > 0)) AND (deposit IS NULL OR deposit >= 0) AND (advance IS NULL OR advance >= 0) AND (service_charge IS NULL OR service_charge >= 0))");
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_status CHECK (status IN ('draft','submitted','changes_requested','published','paused','expired','withdrawn','rejected'))");
        DB::statement("ALTER TABLE property_listings ADD CONSTRAINT property_listings_occupancy CHECK (occupancy IN ('available','under_negotiation','held','leased','unavailable'))");
        DB::statement('ALTER TABLE property_listings ADD CONSTRAINT property_listings_public_point CHECK ((public_lat IS NULL) = (public_lng IS NULL) AND (public_lat IS NULL OR (public_lat BETWEEN 5.8 AND 10.0 AND public_lng BETWEEN 79.5 AND 82.0)))');

        Schema::create('property_inquiries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('listing_id')->constrained('property_listings')->restrictOnDelete();
            $table->foreignUuid('seeker_actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('purpose', 5);                        // rent | lease
            $table->decimal('area_needed', 12, 2)->nullable();
            $table->date('move_in')->nullable();
            $table->unsignedSmallInteger('duration_months')->nullable();
            $table->decimal('budget', 14, 2)->nullable();
            $table->string('intended_use', 300);
            $table->string('message', 2000)->nullable();
            $table->string('status', 20)->default('open');       // open | answered | details_requested | declined | closed
            $table->string('decline_reason', 300)->nullable();
            $table->timestamp('address_shared_at')->nullable();  // owner disclosed exact address to this seeker (consent logged)
            $table->timestamps();
            $table->index(['listing_id', 'status']);
            $table->index('seeker_actor_id');
        });
        DB::statement("ALTER TABLE property_inquiries ADD CONSTRAINT property_inquiries_purpose CHECK (purpose IN ('rent','lease'))");
        DB::statement("ALTER TABLE property_inquiries ADD CONSTRAINT property_inquiries_status CHECK (status IN ('open','answered','details_requested','declined','closed'))");
        DB::statement("CREATE UNIQUE INDEX property_inquiries_one_open ON property_inquiries (listing_id, seeker_actor_id) WHERE status IN ('open','answered','details_requested')");

        Schema::create('property_viewings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('inquiry_id')->constrained('property_inquiries')->restrictOnDelete();
            $table->foreignUuid('listing_id')->constrained('property_listings')->restrictOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('alt_starts_at')->nullable();      // owner's alternative proposal
            $table->string('proposed_by', 6);                    // seeker | owner
            $table->string('status', 12)->default('proposed');  // proposed | confirmed | cancelled | declined | completed | no_show | expired
            $table->boolean('exclusive')->default(true);
            $table->string('cancel_reason', 300)->nullable();
            $table->string('cancelled_by', 6)->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'status']);
        });
        DB::statement("ALTER TABLE property_viewings ADD CONSTRAINT property_viewings_time CHECK (ends_at > starts_at AND ends_at <= starts_at + interval '4 hours')");
        DB::statement("ALTER TABLE property_viewings ADD CONSTRAINT property_viewings_status CHECK (status IN ('proposed','confirmed','cancelled','declined','completed','no_show','expired'))");
        DB::statement("ALTER TABLE property_viewings ADD CONSTRAINT property_viewings_by CHECK (proposed_by IN ('seeker','owner') AND (cancelled_by IS NULL OR cancelled_by IN ('seeker','owner')))");
        DB::statement("ALTER TABLE property_viewings ADD CONSTRAINT property_viewings_no_overlap EXCLUDE USING gist (listing_id WITH =, tsrange(starts_at, ends_at) WITH &&) WHERE (status = 'confirmed' AND exclusive)");

        Schema::create('property_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('inquiry_id')->constrained('property_inquiries')->restrictOnDelete();
            $table->foreignUuid('sender_actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('body', 2000);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['inquiry_id', 'created_at']);
        });

        Schema::create('property_favorites', function (Blueprint $table) {
            $table->foreignUuid('actor_id')->constrained('actors')->cascadeOnDelete();
            $table->foreignUuid('listing_id')->constrained('property_listings')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->primary(['actor_id', 'listing_id']);
        });

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message'))");
    }

    public function down(): void
    {
        DB::table('notifications')->whereIn('kind', ['property_inquiry', 'property_update', 'property_message'])->delete();
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message'))");
        foreach (['property_favorites', 'property_messages', 'property_viewings', 'property_inquiries', 'property_listings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
