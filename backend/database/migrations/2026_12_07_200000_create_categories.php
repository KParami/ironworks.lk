<?php

use App\Domain\Catalog\Services\CategoryImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-024 (CAT-01/06): service categories — families (A…K) and leaves (A.01…). Codes never change and rows are never
 * deleted (disable instead), so old requests keep their category. Titles and search words in en/si/ta.
 * The reviewed seed (database/data/service_categories_v1.csv) is imported here; re-importing changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 12)->unique();
            $table->uuid('parent_id')->nullable();
            $table->string('level', 10);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->jsonb('title');
            $table->jsonb('synonyms')->default('{}');
            $table->string('module', 20);
            $table->string('role', 40);
            $table->string('verification_level', 60);
            $table->jsonb('alert_tags')->default('[]');
            $table->boolean('enabled')->default(false);
            $table->boolean('titles_edited')->default(false); // staff changed titles: the importer leaves them alone
            $table->boolean('titles_reviewed')->default(false); // native-speaker review done (LOC-02)
            $table->timestamps();
            $table->index(['parent_id', 'sort_order']);
        });
        // Self-reference added after the table exists (Postgres needs the primary key first).
        Schema::table('categories', fn (Blueprint $table) => $table->foreign('parent_id')->references('id')->on('categories')->restrictOnDelete());
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_level CHECK (level IN ('family','leaf'))");
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_family_root CHECK ((level = 'family') = (parent_id IS NULL))");
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_module CHECK (module IN ('service_request','materials','labour','rental','property'))");
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_code CHECK (code ~ '^[A-Z](\\.[0-9]{2})?$')");

        app(CategoryImporter::class)->import(database_path('data/service_categories_v1.csv'));
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
