<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lease offers and lease records (IW-090; WH-06/08). Behind its own `lease` module switch.
 * - property_lease_offers: versioned, immutable offer terms per inquiry (a change is a new version).
 * - property_leases: one per accepted offer; exclusive premises cannot have overlapping held/confirmed/active leases
 *   (EXCLUDE) — two concurrent acceptances produce one winner. Records which version of the admin-published
 *   lease terms (legal document kind `lease_terms`) the seeker acknowledged.
 * - property_lease_events: append-only handover / notice / payment declaration / return records.
 * No money is collected or held: payment entries are declarations only.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT legal_documents_kind');
        DB::statement("ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_kind CHECK (kind IN ('terms','privacy','community','ads','refunds','cookies','lease_terms'))");

        Schema::create('property_lease_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('inquiry_id')->constrained('property_inquiries')->restrictOnDelete();
            $table->foreignUuid('listing_id')->constrained('property_listings')->restrictOnDelete();
            $table->foreignUuid('owner_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('seeker_actor_id')->constrained('actors')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('unit', 120);
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('rent', 14, 2);
            $table->string('rent_period', 5);
            $table->string('payment_schedule', 300);
            $table->decimal('deposit', 14, 2)->nullable();
            $table->decimal('advance', 14, 2)->nullable();
            $table->string('fees', 500)->nullable();
            $table->string('inclusions', 500)->nullable();
            $table->string('restrictions', 500)->nullable();
            $table->string('maintenance', 500)->nullable();
            $table->unsignedSmallInteger('notice_days')->nullable();
            $table->string('renewal', 500)->nullable();
            $table->string('conditions', 2000)->nullable();
            $table->date('valid_until');
            $table->string('status', 12)->default('sent'); // sent | superseded | withdrawn | accepted | declined | expired
            $table->timestamps();
            $table->unique(['inquiry_id', 'version']);
        });
        DB::statement("ALTER TABLE property_lease_offers ADD CONSTRAINT property_lease_offers_status CHECK (status IN ('sent','superseded','withdrawn','accepted','declined','expired'))");
        DB::statement("ALTER TABLE property_lease_offers ADD CONSTRAINT property_lease_offers_terms CHECK (end_date >= start_date AND rent > 0 AND rent_period IN ('day','month','year') AND (deposit IS NULL OR deposit >= 0) AND (advance IS NULL OR advance >= 0))");
        DB::statement("CREATE UNIQUE INDEX property_lease_offers_one_sent ON property_lease_offers (inquiry_id) WHERE status = 'sent'");
        // Offer terms are evidence: only status may change after the offer is sent.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION property_lease_offers_frozen() RETURNS trigger AS $$
BEGIN
  IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'lease offers cannot be deleted'; END IF;
  IF (to_jsonb(NEW) - 'status' - 'updated_at') IS DISTINCT FROM (to_jsonb(OLD) - 'status' - 'updated_at') THEN
    RAISE EXCEPTION 'lease offer terms cannot be changed; send a new version';
  END IF;
  RETURN NEW;
END; $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS property_lease_offers_frozen ON property_lease_offers;
CREATE TRIGGER property_lease_offers_frozen BEFORE UPDATE OR DELETE ON property_lease_offers FOR EACH ROW EXECUTE FUNCTION property_lease_offers_frozen();
SQL);

        Schema::create('property_leases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('offer_id')->unique()->constrained('property_lease_offers')->restrictOnDelete();
            $table->foreignUuid('listing_id')->constrained('property_listings')->restrictOnDelete();
            $table->foreignUuid('owner_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('seeker_actor_id')->constrained('actors')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 12)->default('accepted'); // accepted | confirmed | active | ended | declined | cancelled | disputed
            $table->foreignUuid('terms_document_id')->constrained('legal_documents')->restrictOnDelete();
            $table->unsignedInteger('terms_version');
            $table->string('terms_locale', 2);
            $table->timestamp('acknowledged_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->string('closed_reason', 300)->nullable();
            $table->string('closed_by', 6)->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'status']);
            $table->index('seeker_actor_id');
            $table->index('owner_actor_id');
        });
        DB::statement("ALTER TABLE property_leases ADD CONSTRAINT property_leases_status CHECK (status IN ('accepted','confirmed','active','ended','declined','cancelled','disputed'))");
        DB::statement('ALTER TABLE property_leases ADD CONSTRAINT property_leases_dates CHECK (end_date >= start_date)');
        DB::statement("ALTER TABLE property_leases ADD CONSTRAINT property_leases_no_overlap EXCLUDE USING gist (listing_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE (status IN ('accepted','confirmed','active','disputed'))");

        Schema::create('property_lease_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lease_id')->constrained('property_leases')->restrictOnDelete();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('side', 6);
            $table->string('kind', 20);
            $table->string('body', 2000);
            $table->decimal('amount', 14, 2)->nullable();
            $table->date('event_date')->nullable();
            $table->timestamp('created_at');
            $table->index(['lease_id', 'created_at']);
        });
        DB::statement("ALTER TABLE property_lease_events ADD CONSTRAINT property_lease_events_kind CHECK (kind IN ('handover','note','payment_declared','renewal_request','termination_notice','return','dispute','status'))");
        DB::statement("ALTER TABLE property_lease_events ADD CONSTRAINT property_lease_events_side CHECK (side IN ('owner','seeker','system'))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION property_lease_events_append_only() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'lease records are append-only';
END; $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS property_lease_events_append_only ON property_lease_events;
CREATE TRIGGER property_lease_events_append_only BEFORE UPDATE OR DELETE ON property_lease_events FOR EACH ROW EXECUTE FUNCTION property_lease_events_append_only();
SQL);

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message','lease_update'))");
    }

    public function down(): void
    {
        if (DB::table('legal_documents')->where('kind', 'lease_terms')->where('status', '<>', 'draft')->exists()) {
            throw new RuntimeException('Published lease terms exist; they are legal evidence and are not removed by a rollback.');
        }
        DB::table('notifications')->where('kind', 'lease_update')->delete();
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message'))");
        Schema::dropIfExists('property_lease_events');
        Schema::dropIfExists('property_leases');
        Schema::dropIfExists('property_lease_offers');
        DB::unprepared('DROP FUNCTION IF EXISTS property_lease_events_append_only(); DROP FUNCTION IF EXISTS property_lease_offers_frozen();');
        DB::table('legal_documents')->where('kind', 'lease_terms')->delete();
        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT legal_documents_kind');
        DB::statement("ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_kind CHECK (kind IN ('terms','privacy','community','ads','refunds','cookies'))");
    }
};
