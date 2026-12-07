<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-032/037/040 (FR-JOB-01…03, FR-BID-01…03, FR-COM-01…04): service requests, quotes and the private conversation
 * between a customer and one quoting provider. Requests show only the district and a town/area name in public —
 * never an exact address or phone number. Table name `service_requests` (Laravel already uses `jobs` for its queue).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('customer_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->string('source_locale', 2);
            $table->string('district', 5);
            $table->string('area', 60)->nullable();
            $table->string('scope', 10)->default('both');
            $table->decimal('budget_min', 14, 2)->nullable();
            $table->decimal('budget_max', 14, 2)->nullable();
            $table->string('timing', 12)->default('flexible');
            $table->string('status', 12)->default('open');
            $table->timestamp('closes_at');
            $table->foreignUuid('awarded_quote_id')->nullable();
            $table->timestamp('awarded_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 300)->nullable();
            $table->timestamps();
            $table->index(['status', 'category_id', 'district', 'closes_at']);
            $table->index('customer_actor_id');
        });
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_status CHECK (status IN ('open','closed','awarded','cancelled','expired'))");
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_scope CHECK (scope IN ('labour','material','both'))");
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_timing CHECK (timing IN ('urgent','this_week','this_month','flexible'))");
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_district CHECK (district ~ '^LK-[0-9]{2}$')");
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_locale CHECK (source_locale IN ('en','si','ta'))");
        DB::statement('ALTER TABLE service_requests ADD CONSTRAINT service_requests_budget CHECK ((budget_min IS NULL OR budget_min > 0) AND (budget_max IS NULL OR budget_max > 0) AND (budget_min IS NULL OR budget_max IS NULL OR budget_min <= budget_max))');
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_awarded CHECK ((status = 'awarded') = (awarded_quote_id IS NOT NULL AND awarded_at IS NOT NULL))");
        DB::statement('ALTER TABLE service_requests ADD CONSTRAINT service_requests_hidden CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL))');

        Schema::create('quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('service_requests')->restrictOnDelete();
            $table->foreignUuid('provider_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('price_basis', 12);
            $table->string('unit', 30)->nullable();
            $table->string('includes', 10)->default('both');
            $table->text('message');
            $table->unsignedSmallInteger('start_in_days')->nullable();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->date('valid_until');
            $table->string('status', 12)->default('active');
            $table->timestamps();
            $table->unique(['request_id', 'provider_actor_id']);
            $table->index(['provider_actor_id', 'status']);
        });
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_status CHECK (status IN ('active','accepted','declined','withdrawn'))");
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_basis CHECK (price_basis IN ('fixed','hourly','daily','per_unit','estimate'))");
        DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_amount CHECK (amount IS NOT NULL AND amount > 0)');
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_unit CHECK (price_basis <> 'per_unit' OR unit IS NOT NULL)");
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_includes CHECK (includes IN ('labour','material','both'))");
        DB::statement("CREATE UNIQUE INDEX quotes_one_accepted ON quotes (request_id) WHERE status = 'accepted'");
        Schema::table('service_requests', fn (Blueprint $t) => $t->foreign('awarded_quote_id')->references('id')->on('quotes')->restrictOnDelete());

        Schema::create('quote_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('quote_id')->constrained('quotes')->cascadeOnDelete();
            $table->foreignUuid('sender_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['quote_id', 'created_at']);
        });
        DB::statement('ALTER TABLE quote_messages ADD CONSTRAINT quote_messages_body CHECK (length(body) BETWEEN 1 AND 2000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_messages');
        Schema::table('service_requests', fn (Blueprint $t) => $t->dropForeign(['awarded_quote_id']));
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('service_requests');
    }
};
