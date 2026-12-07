<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-091 (FR-REN-01…08, DATA-03): equipment rental.
 *  - rental_items: what a rental provider offers (public), with day/week/month rates, deposit and charges disclosed.
 *  - rental_units: each physical unit (internal code, PRIVATE serial, condition, status).
 *  - rental_blocks: a unit is busy for a date range (booking, maintenance or manual). EXCLUDE constraint: one unit can never
 *    have two live blocks on overlapping dates — the database refuses double booking even under races.
 *  - rental_bookings: customer request → provider decision → handover → return → charges → completed.
 *  - rental_records: handover / return evidence; rental_charges: itemised late/damage charges the customer accepts or disputes;
 *    rental_unit_logs: checks and maintenance (a returned unit is rentable again only after a check).
 * Money: numeric(14,2). Deposits are only recorded — the platform never holds them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->string('source_locale', 2);
            $table->string('brand', 60)->nullable();
            $table->string('model', 60)->nullable();
            $table->string('specs', 1000)->nullable();
            $table->string('condition', 10)->default('good');
            $table->string('district', 5);
            $table->string('area', 60)->nullable();
            $table->boolean('delivery')->default(false);
            $table->string('operator', 10)->default('none');
            $table->decimal('rate_day', 14, 2);
            $table->decimal('rate_week', 14, 2)->nullable();
            $table->decimal('rate_month', 14, 2)->nullable();
            $table->decimal('rate_hour', 14, 2)->nullable();
            $table->decimal('deposit', 14, 2)->nullable();
            $table->string('charges_note', 1000)->nullable();
            $table->unsignedSmallInteger('min_days')->default(1);
            $table->boolean('published')->default(false);
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 300)->nullable();
            $table->timestamps();
            $table->index(['published', 'category_id', 'district']);
            $table->index('actor_id');
        });
        DB::statement("ALTER TABLE rental_items ADD CONSTRAINT rental_items_condition CHECK (condition IN ('new','good','fair'))");
        DB::statement("ALTER TABLE rental_items ADD CONSTRAINT rental_items_operator CHECK (operator IN ('none','optional','required'))");
        DB::statement("ALTER TABLE rental_items ADD CONSTRAINT rental_items_district CHECK (district ~ '^LK-[0-9]{2}$')");
        DB::statement("ALTER TABLE rental_items ADD CONSTRAINT rental_items_locale CHECK (source_locale IN ('en','si','ta'))");
        DB::statement('ALTER TABLE rental_items ADD CONSTRAINT rental_items_rates CHECK (rate_day > 0 AND (rate_week IS NULL OR rate_week > 0) AND (rate_month IS NULL OR rate_month > 0) AND (rate_hour IS NULL OR rate_hour > 0) AND (deposit IS NULL OR deposit >= 0))');
        DB::statement('ALTER TABLE rental_items ADD CONSTRAINT rental_items_min_days CHECK (min_days BETWEEN 1 AND 90)');
        DB::statement('ALTER TABLE rental_items ADD CONSTRAINT rental_items_hidden CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL))');

        Schema::create('rental_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->constrained('rental_items')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('serial', 60)->nullable();
            $table->string('condition_note', 500)->nullable();
            $table->string('status', 12)->default('available');
            $table->timestamps();
            $table->unique(['item_id', 'code']);
        });
        DB::statement("ALTER TABLE rental_units ADD CONSTRAINT rental_units_status CHECK (status IN ('available','needs_check','maintenance','retired'))");

        Schema::create('rental_bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('item_id')->constrained('rental_items')->restrictOnDelete();
            $table->foreignUuid('provider_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('customer_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->date('start_date');
            $table->date('end_date');
            $table->date('proposed_start')->nullable();
            $table->date('proposed_end')->nullable();
            $table->date('extension_end')->nullable();
            $table->boolean('delivery')->default(false);
            $table->boolean('with_operator')->default(false);
            $table->string('site_district', 5);
            $table->string('site_area', 60)->nullable();
            $table->string('purpose', 500);
            $table->string('site_access', 500)->nullable();
            $table->decimal('rate_day', 14, 2);
            $table->decimal('rate_week', 14, 2)->nullable();
            $table->decimal('rate_month', 14, 2)->nullable();
            $table->decimal('rental_amount', 14, 2);
            $table->decimal('deposit_amount', 14, 2)->nullable();
            $table->string('charges_note', 1000)->nullable();
            $table->decimal('deposit_received', 14, 2)->nullable();
            $table->decimal('deposit_returned', 14, 2)->nullable();
            $table->string('status', 12)->default('requested');
            $table->string('decline_reason', 300)->nullable();
            $table->string('cancelled_by', 10)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('handed_over_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['provider_actor_id', 'status']);
            $table->index(['customer_actor_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
        DB::statement("ALTER TABLE rental_bookings ADD CONSTRAINT rental_bookings_status CHECK (status IN ('requested','proposed','confirmed','active','returned','completed','declined','cancelled','expired'))");
        DB::statement('ALTER TABLE rental_bookings ADD CONSTRAINT rental_bookings_dates CHECK (start_date <= end_date AND (proposed_start IS NULL) = (proposed_end IS NULL) AND (proposed_start IS NULL OR proposed_start <= proposed_end) AND (extension_end IS NULL OR extension_end > end_date))');
        DB::statement('ALTER TABLE rental_bookings ADD CONSTRAINT rental_bookings_quantity CHECK (quantity BETWEEN 1 AND 50)');
        DB::statement('ALTER TABLE rental_bookings ADD CONSTRAINT rental_bookings_money CHECK (rate_day > 0 AND rental_amount > 0 AND (deposit_amount IS NULL OR deposit_amount >= 0) AND (deposit_received IS NULL OR deposit_received >= 0) AND (deposit_returned IS NULL OR deposit_returned >= 0) AND (deposit_returned IS NULL OR deposit_received IS NULL OR deposit_returned <= deposit_received))');
        DB::statement("ALTER TABLE rental_bookings ADD CONSTRAINT rental_bookings_district CHECK (site_district ~ '^LK-[0-9]{2}$')");
        DB::statement("ALTER TABLE rental_bookings ADD CONSTRAINT rental_bookings_cancelled CHECK ((status = 'cancelled') = (cancelled_by IS NOT NULL) AND (cancelled_by IS NULL OR cancelled_by IN ('customer','provider')))");
        DB::statement('ALTER TABLE rental_bookings ADD CONSTRAINT rental_bookings_parties CHECK (provider_actor_id <> customer_actor_id)');

        Schema::create('rental_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->constrained('rental_units')->restrictOnDelete();
            $table->foreignUuid('booking_id')->nullable()->constrained('rental_bookings')->restrictOnDelete();
            $table->string('kind', 12);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('note', 300)->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['booking_id']);
        });
        DB::statement("ALTER TABLE rental_blocks ADD CONSTRAINT rental_blocks_kind CHECK (kind IN ('booking','maintenance','manual') AND ((kind = 'booking') = (booking_id IS NOT NULL)))");
        DB::statement('ALTER TABLE rental_blocks ADD CONSTRAINT rental_blocks_dates CHECK (start_date <= end_date)');
        // The guarantee: one unit, never two live blocks on overlapping days (btree_gist, INT-04).
        DB::statement("ALTER TABLE rental_blocks ADD CONSTRAINT rental_blocks_no_overlap EXCLUDE USING gist (unit_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE (released_at IS NULL)");

        Schema::create('rental_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('rental_bookings')->restrictOnDelete();
            $table->string('kind', 10);
            $table->jsonb('unit_codes');
            $table->string('condition_note', 1000);
            $table->string('accessories', 500)->nullable();
            $table->string('meter_reading', 30)->nullable();
            $table->string('fuel_level', 30)->nullable();
            $table->foreignUuid('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('customer_ack_at')->nullable();
            $table->string('customer_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'kind']);
        });
        DB::statement("ALTER TABLE rental_records ADD CONSTRAINT rental_records_kind CHECK (kind IN ('handover','return'))");

        Schema::create('rental_charges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('rental_bookings')->restrictOnDelete();
            $table->string('kind', 10);
            $table->string('description', 300);
            $table->decimal('amount', 14, 2);
            $table->string('status', 10)->default('proposed');
            $table->string('customer_note', 500)->nullable();
            $table->timestamps();
            $table->index('booking_id');
        });
        DB::statement("ALTER TABLE rental_charges ADD CONSTRAINT rental_charges_kind CHECK (kind IN ('late','damage','fuel','cleaning','delivery','other'))");
        DB::statement("ALTER TABLE rental_charges ADD CONSTRAINT rental_charges_status CHECK (status IN ('proposed','accepted','disputed','withdrawn'))");
        DB::statement('ALTER TABLE rental_charges ADD CONSTRAINT rental_charges_amount CHECK (amount > 0)');

        Schema::create('rental_unit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->constrained('rental_units')->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('note', 500);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['unit_id', 'created_at']);
        });
        DB::statement("ALTER TABLE rental_unit_logs ADD CONSTRAINT rental_unit_logs_kind CHECK (kind IN ('check','maintenance','repair','status'))");

        Schema::create('rental_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('rental_bookings')->cascadeOnDelete();
            $table->foreignUuid('sender_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['booking_id', 'created_at']);
        });
        DB::statement('ALTER TABLE rental_messages ADD CONSTRAINT rental_messages_body CHECK (length(body) BETWEEN 1 AND 2000)');

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM notifications WHERE kind LIKE 'rental\\_%'");
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply'))");
        foreach (['rental_messages', 'rental_unit_logs', 'rental_charges', 'rental_records', 'rental_blocks', 'rental_bookings', 'rental_units', 'rental_items'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
