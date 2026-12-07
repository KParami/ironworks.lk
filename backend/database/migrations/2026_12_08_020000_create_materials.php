<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-093 (FR-MAT-01…08, DATA-04): building materials, part 1 — products with fixed or quote-only prices, stock with a
 * movement ledger, direct orders that reserve stock atomically (stock can never go below zero), delivery lines that can
 * never exceed the ordered quantity, receipt acknowledgement and problem reports. Money numeric(14,2); quantities
 * numeric(14,3). Payment for goods is between customer and supplier: the platform never holds it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->text('description');
            $table->string('source_locale', 2);
            $table->string('brand', 60)->nullable();
            $table->string('sku', 40)->nullable();
            $table->jsonb('attributes');
            $table->string('unit', 10);
            $table->string('pricing', 10)->default('fixed');
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('min_order', 14, 3)->default(1);
            $table->decimal('stock', 14, 3)->default(0);
            $table->decimal('low_stock_at', 14, 3)->nullable();
            $table->string('district', 5);
            $table->string('area', 60)->nullable();
            $table->boolean('collect')->default(true);
            $table->decimal('delivery_fee', 14, 2)->nullable();
            $table->string('delivery_note', 500)->nullable();
            $table->boolean('published')->default(false);
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 300)->nullable();
            $table->timestamps();
            $table->index(['published', 'category_id', 'district']);
            $table->index('actor_id');
        });
        DB::statement("ALTER TABLE material_products ADD CONSTRAINT material_products_unit CHECK (unit IN ('piece','kg','ton','bag','sheet','length','m','m2','m3','litre','box','roll','set','cube'))");
        DB::statement("ALTER TABLE material_products ADD CONSTRAINT material_products_pricing CHECK ((pricing = 'fixed' AND price > 0) OR (pricing = 'quote' AND price IS NULL))");
        DB::statement('ALTER TABLE material_products ADD CONSTRAINT material_products_qty CHECK (min_order > 0 AND stock >= 0 AND (low_stock_at IS NULL OR low_stock_at >= 0))');
        DB::statement('ALTER TABLE material_products ADD CONSTRAINT material_products_delivery CHECK ((delivery_fee IS NULL OR delivery_fee >= 0) AND (collect OR delivery_fee IS NOT NULL))');
        DB::statement("ALTER TABLE material_products ADD CONSTRAINT material_products_district CHECK (district ~ '^LK-[0-9]{2}$')");
        DB::statement("ALTER TABLE material_products ADD CONSTRAINT material_products_locale CHECK (source_locale IN ('en','si','ta'))");
        DB::statement('ALTER TABLE material_products ADD CONSTRAINT material_products_hidden CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL))');

        Schema::create('material_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('product_id')->constrained('material_products')->restrictOnDelete();
            $table->foreignUuid('supplier_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('customer_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('product_name', 120);
            $table->string('unit', 10);
            $table->decimal('quantity', 14, 3);
            $table->decimal('delivered_qty', 14, 3)->default(0);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('goods_amount', 14, 2);
            $table->string('fulfilment', 10);
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->string('site_district', 5);
            $table->string('site_area', 60)->nullable();
            $table->date('needed_by')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 12)->default('placed');
            $table->boolean('stock_held')->default(true);
            $table->string('reason', 300)->nullable();
            $table->string('cancelled_by', 10)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['supplier_actor_id', 'status']);
            $table->index(['customer_actor_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
        DB::statement("ALTER TABLE material_orders ADD CONSTRAINT material_orders_status CHECK (status IN ('placed','confirmed','preparing','ready','dispatched','delivered','completed','declined','cancelled','expired','disputed'))");
        DB::statement("ALTER TABLE material_orders ADD CONSTRAINT material_orders_fulfilment CHECK (fulfilment IN ('collect','deliver'))");
        // Never deliver more than was ordered (FR-MAT-07).
        DB::statement('ALTER TABLE material_orders ADD CONSTRAINT material_orders_qty CHECK (quantity > 0 AND delivered_qty >= 0 AND delivered_qty <= quantity)');
        DB::statement('ALTER TABLE material_orders ADD CONSTRAINT material_orders_money CHECK (unit_price > 0 AND goods_amount > 0 AND delivery_fee >= 0 AND total = goods_amount + delivery_fee)');
        DB::statement("ALTER TABLE material_orders ADD CONSTRAINT material_orders_district CHECK (site_district ~ '^LK-[0-9]{2}$')");
        DB::statement('ALTER TABLE material_orders ADD CONSTRAINT material_orders_parties CHECK (supplier_actor_id <> customer_actor_id)');
        DB::statement("ALTER TABLE material_orders ADD CONSTRAINT material_orders_cancelled CHECK ((status = 'cancelled') = (cancelled_by IS NOT NULL) AND (cancelled_by IS NULL OR cancelled_by IN ('customer','supplier')))");

        Schema::create('material_stock_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained('material_products')->restrictOnDelete();
            $table->foreignUuid('order_id')->nullable()->constrained('material_orders')->restrictOnDelete();
            $table->decimal('change', 14, 3);
            $table->decimal('balance', 14, 3);
            $table->string('reason', 12);
            $table->string('note', 300)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'created_at']);
        });
        DB::statement("ALTER TABLE material_stock_moves ADD CONSTRAINT material_stock_moves_reason CHECK (reason IN ('restock','adjust','reserve','release','return','damaged','count'))");
        DB::statement('ALTER TABLE material_stock_moves ADD CONSTRAINT material_stock_moves_balance CHECK (balance >= 0 AND change <> 0)');
        // The ledger is history: rows are never changed or deleted.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION material_stock_moves_frozen() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'stock movements cannot be changed or deleted';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER material_stock_moves_frozen BEFORE UPDATE OR DELETE ON material_stock_moves FOR EACH ROW EXECUTE FUNCTION material_stock_moves_frozen();
SQL);

        Schema::create('material_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('material_orders')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('vehicle', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('customer_ack_at')->nullable();
            $table->timestamps();
            $table->index('order_id');
        });
        DB::statement('ALTER TABLE material_deliveries ADD CONSTRAINT material_deliveries_qty CHECK (quantity > 0)');

        Schema::create('material_issues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('material_orders')->restrictOnDelete();
            $table->string('kind', 10);
            $table->decimal('quantity', 14, 3)->nullable();
            $table->string('description', 1000);
            $table->string('wants', 12);
            $table->string('status', 12)->default('open');
            $table->string('supplier_note', 500)->nullable();
            $table->timestamps();
            $table->index('order_id');
        });
        DB::statement("ALTER TABLE material_issues ADD CONSTRAINT material_issues_kind CHECK (kind IN ('wrong','damaged','missing','quality','other'))");
        DB::statement("ALTER TABLE material_issues ADD CONSTRAINT material_issues_wants CHECK (wants IN ('replacement','refund','return','other'))");
        DB::statement("ALTER TABLE material_issues ADD CONSTRAINT material_issues_status CHECK (status IN ('open','agreed','rejected'))");
        DB::statement('ALTER TABLE material_issues ADD CONSTRAINT material_issues_qty CHECK (quantity IS NULL OR quantity > 0)');

        Schema::create('material_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('material_orders')->cascadeOnDelete();
            $table->foreignUuid('sender_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'created_at']);
        });
        DB::statement('ALTER TABLE material_messages ADD CONSTRAINT material_messages_body CHECK (length(body) BETWEEN 1 AND 2000)');

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM notifications WHERE kind LIKE 'material\\_%'");
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message'))");
        DB::unprepared('DROP TRIGGER IF EXISTS material_stock_moves_frozen ON material_stock_moves; DROP FUNCTION IF EXISTS material_stock_moves_frozen();');
        foreach (['material_messages', 'material_issues', 'material_deliveries', 'material_stock_moves', 'material_orders', 'material_products'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
