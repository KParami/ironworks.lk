<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Building materials, part 2 (IW-098, FR-MAT-04/05): a customer's request for quotation with several lines (a BOQ),
 * supplier quotes as immutable versions, and acceptance of one exact version.
 */
return new class extends Migration
{
    private const OLD_KINDS = "'new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message','lease_update','job_match','job_application','job_update','job_message','report_update','saved_search_match'";

    private const UNITS = "'piece','kg','ton','bag','sheet','length','m','m2','m3','litre','box','roll','set','cube'";

    public function up(): void
    {
        Schema::create('material_rfqs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 16)->unique();
            $table->uuid('customer_actor_id');
            $table->uuid('created_by_user_id');
            $table->string('title', 120);
            $table->text('notes')->nullable();
            $table->string('source_locale', 2);
            $table->string('district', 5);
            $table->string('town', 60);
            $table->text('site_access')->nullable();          // shown only to the supplier whose quote is accepted
            $table->date('required_by');
            $table->string('fulfilment', 10);                 // delivery | collection | either
            $table->boolean('alternatives_allowed')->default(false);
            $table->string('status', 10)->default('open');    // open | closed | awarded | cancelled
            $table->timestamp('closes_at');
            $table->uuid('accepted_version_id')->nullable();
            $table->timestamp('awarded_at')->nullable();
            $table->timestamps();
            $table->foreign('customer_actor_id')->references('id')->on('actors');
            $table->foreign('created_by_user_id')->references('id')->on('users');
            $table->index(['status', 'district', 'closes_at']);
            $table->index(['customer_actor_id', 'status']);
        });
        DB::statement("ALTER TABLE material_rfqs ADD CONSTRAINT material_rfqs_status CHECK (status IN ('open','closed','awarded','cancelled'))");
        DB::statement("ALTER TABLE material_rfqs ADD CONSTRAINT material_rfqs_fulfilment CHECK (fulfilment IN ('delivery','collection','either'))");
        DB::statement("ALTER TABLE material_rfqs ADD CONSTRAINT material_rfqs_award CHECK ((status = 'awarded') = (accepted_version_id IS NOT NULL AND awarded_at IS NOT NULL))");

        Schema::create('material_rfq_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('rfq_id');
            $table->smallInteger('line_no');
            $table->uuid('category_id');
            $table->string('description', 300);
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 10);
            $table->foreign('rfq_id')->references('id')->on('material_rfqs')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('categories');
            $table->unique(['rfq_id', 'line_no']);
        });
        DB::statement('ALTER TABLE material_rfq_items ADD CONSTRAINT material_rfq_items_qty CHECK (quantity > 0 AND line_no BETWEEN 1 AND 50)');
        DB::statement('ALTER TABLE material_rfq_items ADD CONSTRAINT material_rfq_items_unit CHECK (unit IN ('.self::UNITS.'))');

        Schema::create('material_quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 16)->unique();
            $table->uuid('rfq_id');
            $table->uuid('supplier_actor_id');
            $table->string('status', 10)->default('active');  // active | withdrawn | accepted | declined
            $table->smallInteger('current_version')->default(0);
            $table->timestamps();
            $table->foreign('rfq_id')->references('id')->on('material_rfqs');
            $table->foreign('supplier_actor_id')->references('id')->on('actors');
            $table->unique(['rfq_id', 'supplier_actor_id']);
            $table->index(['supplier_actor_id', 'status']);
        });
        DB::statement("ALTER TABLE material_quotes ADD CONSTRAINT material_quotes_status CHECK (status IN ('active','withdrawn','accepted','declined'))");
        // At most one accepted quote per request, enforced by the database.
        DB::statement("CREATE UNIQUE INDEX material_quotes_one_accepted ON material_quotes (rfq_id) WHERE status = 'accepted'");

        Schema::create('material_quote_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('quote_id');
            $table->smallInteger('version');
            $table->uuid('created_by_user_id');
            $table->date('valid_until');
            $table->decimal('items_total', 14, 2);
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->decimal('loading_fee', 14, 2)->default(0);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('tax', 14, 2)->default(0);
            $table->string('tax_note', 120)->nullable();
            $table->decimal('total', 14, 2);
            $table->string('fulfilment', 10);                 // delivery | collection
            $table->date('available_from');
            $table->text('notes')->nullable();
            $table->timestamp('created_at');
            $table->foreign('quote_id')->references('id')->on('material_quotes');
            $table->foreign('created_by_user_id')->references('id')->on('users');
            $table->unique(['quote_id', 'version']);
        });
        DB::statement('ALTER TABLE material_quote_versions ADD CONSTRAINT material_quote_versions_money CHECK (items_total > 0 AND delivery_fee >= 0 AND loading_fee >= 0 AND discount >= 0 AND tax >= 0 AND discount <= items_total AND total = items_total + delivery_fee + loading_fee - discount + tax)');
        DB::statement("ALTER TABLE material_quote_versions ADD CONSTRAINT material_quote_versions_fulfilment CHECK (fulfilment IN ('delivery','collection'))");

        Schema::create('material_quote_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('version_id');
            $table->uuid('rfq_item_id');
            $table->boolean('available');
            $table->decimal('quantity', 14, 3)->nullable();
            $table->decimal('unit_price', 14, 2)->nullable();
            $table->decimal('line_total', 14, 2)->nullable();
            $table->string('offered_spec', 300)->nullable(); // variant / brand / grade offered
            $table->boolean('alternative')->default(false);   // differs from what was asked
            $table->foreign('version_id')->references('id')->on('material_quote_versions');
            $table->foreign('rfq_item_id')->references('id')->on('material_rfq_items');
            $table->unique(['version_id', 'rfq_item_id']);
        });
        DB::statement('ALTER TABLE material_quote_lines ADD CONSTRAINT material_quote_lines_values CHECK ((available AND quantity > 0 AND unit_price > 0 AND line_total > 0) OR (NOT available AND quantity IS NULL AND unit_price IS NULL AND line_total IS NULL AND NOT alternative))');

        // Versions and their lines never change once written (FR-MAT-05: the customer accepts an exact version).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION material_quote_frozen() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'material quote versions are immutable' USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER material_quote_versions_frozen BEFORE UPDATE OR DELETE ON material_quote_versions FOR EACH ROW EXECUTE FUNCTION material_quote_frozen();
            CREATE TRIGGER material_quote_lines_frozen BEFORE UPDATE OR DELETE ON material_quote_lines FOR EACH ROW EXECUTE FUNCTION material_quote_frozen();
        SQL);

        Schema::table('material_rfqs', function (Blueprint $table) {
            $table->foreign('accepted_version_id')->references('id')->on('material_quote_versions');
        });

        Schema::create('material_quote_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('quote_id');
            $table->uuid('sender_actor_id');
            $table->uuid('sender_user_id');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->foreign('quote_id')->references('id')->on('material_quotes');
            $table->foreign('sender_actor_id')->references('id')->on('actors');
            $table->foreign('sender_user_id')->references('id')->on('users');
            $table->index(['quote_id', 'created_at']);
        });
        DB::statement('ALTER TABLE material_quote_messages ADD CONSTRAINT material_quote_messages_body CHECK (length(body) BETWEEN 1 AND 2000)');

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement('ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('.self::OLD_KINDS.",'material_rfq','material_quote','material_quote_update','material_quote_message'))");
    }

    public function down(): void
    {
        DB::table('notifications')->whereIn('kind', ['material_rfq', 'material_quote', 'material_quote_update', 'material_quote_message'])->delete();
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement('ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('.self::OLD_KINDS.'))');
        Schema::dropIfExists('material_quote_messages');
        Schema::table('material_rfqs', fn (Blueprint $t) => $t->dropForeign(['accepted_version_id']));
        DB::unprepared('DROP TRIGGER IF EXISTS material_quote_lines_frozen ON material_quote_lines; DROP TRIGGER IF EXISTS material_quote_versions_frozen ON material_quote_versions; DROP FUNCTION IF EXISTS material_quote_frozen();');
        Schema::dropIfExists('material_quote_lines');
        Schema::dropIfExists('material_quote_versions');
        Schema::dropIfExists('material_quotes');
        Schema::dropIfExists('material_rfq_items');
        Schema::dropIfExists('material_rfqs');
    }
};
