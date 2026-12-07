<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-030/031 (FR-DIS-04…07): a provider's public profile, the services they offer (category + price basis) and the
 * districts they serve. Public pages show only these fields — never phone, NIC, exact address or documents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->unique()->constrained('actors')->cascadeOnDelete();
            $table->string('public_name', 80);
            $table->text('bio')->nullable();
            $table->string('bio_locale', 2)->default('en');
            $table->unsignedSmallInteger('years_experience')->nullable();
            $table->unsignedSmallInteger('team_size')->nullable();
            $table->string('base_district', 5)->nullable();
            $table->boolean('published')->default(false);
            $table->timestamp('hidden_at')->nullable(); // hidden by staff (moderation)
            $table->string('hidden_reason', 300)->nullable();
            $table->foreignUuid('hidden_by_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_locale CHECK (bio_locale IN ('en','si','ta'))");
        DB::statement('ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_numbers CHECK ((years_experience IS NULL OR years_experience <= 70) AND (team_size IS NULL OR team_size BETWEEN 1 AND 10000))');
        DB::statement("ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_district CHECK (base_district IS NULL OR base_district ~ '^LK-[0-9]{2}$')");
        DB::statement('ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_hidden CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL))');

        Schema::create('provider_services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('price_basis', 12);
            $table->decimal('price_amount', 14, 2)->nullable();
            $table->string('unit', 30)->nullable();
            $table->string('note', 200)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['profile_id', 'category_id']);
            $table->index('category_id');
        });
        DB::statement("ALTER TABLE provider_services ADD CONSTRAINT provider_services_basis CHECK (price_basis IN ('fixed','starting','hourly','daily','per_unit','quote_only'))");
        DB::statement("ALTER TABLE provider_services ADD CONSTRAINT provider_services_amount CHECK ((price_basis = 'quote_only') = (price_amount IS NULL) AND (price_amount IS NULL OR price_amount > 0))");
        DB::statement("ALTER TABLE provider_services ADD CONSTRAINT provider_services_unit CHECK (price_basis <> 'per_unit' OR unit IS NOT NULL)");

        Schema::create('provider_areas', function (Blueprint $table) {
            $table->foreignUuid('profile_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->string('district', 5);
            $table->primary(['profile_id', 'district']);
            $table->index('district');
        });
        DB::statement("ALTER TABLE provider_areas ADD CONSTRAINT provider_areas_district CHECK (district ~ '^LK-[0-9]{2}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_areas');
        Schema::dropIfExists('provider_services');
        Schema::dropIfExists('provider_profiles');
    }
};
