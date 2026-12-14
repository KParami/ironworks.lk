<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Materials part 3 (IW-101, FR-MAT-05/07): accepting a quote creates a tracked order. The order follows the same flow as
 * a catalogue order (prepare → dispatch → deliveries → issues → received) but has one line per quoted item; deliveries and
 * issues name the line. A quote order holds no stock (the products are not catalogue items) and is one "lot" of 1 at
 * order level, so the existing money and quantity rules still hold; delivery is tracked per line.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE material_orders ALTER COLUMN product_id DROP NOT NULL');
        Schema::table('material_orders', function (Blueprint $table) {
            $table->foreignUuid('rfq_id')->nullable()->constrained('material_rfqs')->restrictOnDelete();
            $table->foreignUuid('quote_version_id')->nullable()->unique()->constrained('material_quote_versions')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE material_orders ADD CONSTRAINT material_orders_source CHECK ((product_id IS NULL) = (quote_version_id IS NOT NULL) AND (rfq_id IS NULL) = (quote_version_id IS NULL) AND (quote_version_id IS NULL OR NOT stock_held))');

        Schema::create('material_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('material_orders')->restrictOnDelete();
            $table->smallInteger('line_no');
            $table->string('description', 300);
            $table->string('offered_spec', 300)->nullable();
            $table->boolean('alternative')->default(false);
            $table->string('unit', 10);
            $table->decimal('quantity', 14, 3);
            $table->decimal('delivered_qty', 14, 3)->default(0);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
            $table->unique(['order_id', 'line_no']);
        });
        DB::statement('ALTER TABLE material_order_lines ADD CONSTRAINT material_order_lines_values CHECK (quantity > 0 AND delivered_qty >= 0 AND delivered_qty <= quantity AND unit_price > 0 AND line_total > 0 AND line_no BETWEEN 1 AND 50)');

        Schema::table('material_deliveries', function (Blueprint $table) {
            $table->foreignUuid('order_line_id')->nullable()->constrained('material_order_lines')->restrictOnDelete();
        });
        Schema::table('material_issues', function (Blueprint $table) {
            $table->foreignUuid('order_line_id')->nullable()->constrained('material_order_lines')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('material_orders')->whereNotNull('quote_version_id')->exists()) {
            throw new RuntimeException('Quote orders exist: export them before rolling back IW-101.');
        }
        Schema::table('material_issues', fn (Blueprint $table) => $table->dropConstrainedForeignId('order_line_id'));
        Schema::table('material_deliveries', fn (Blueprint $table) => $table->dropConstrainedForeignId('order_line_id'));
        Schema::dropIfExists('material_order_lines');
        DB::statement('ALTER TABLE material_orders DROP CONSTRAINT IF EXISTS material_orders_source');
        Schema::table('material_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quote_version_id');
            $table->dropConstrainedForeignId('rfq_id');
        });
        DB::statement('ALTER TABLE material_orders ALTER COLUMN product_id SET NOT NULL');
    }
};
