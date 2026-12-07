<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-028 (LEG-07, MOB-C03): versioned legal documents in en/si/ta with maker-checker publishing, and a record of who
 * accepted which version in which language. IW-047 (FR-COM-08): help articles (FAQ) in three languages.
 * Published versions are never changed or deleted (DB trigger); a change is a new version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->unsignedInteger('version');
            $table->jsonb('title');
            $table->jsonb('body');
            $table->boolean('requires_acceptance')->default(false);
            $table->string('status', 10)->default('draft');
            $table->text('change_note')->nullable();
            $table->foreignUuid('drafted_by_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->foreignUuid('published_by_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'version']);
        });
        DB::statement("ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_kind CHECK (kind IN ('terms','privacy','community','ads','refunds','cookies'))");
        DB::statement("ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_status CHECK (status IN ('draft','published','retired'))");
        DB::statement("ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_published CHECK (status = 'draft' OR (published_at IS NOT NULL AND published_by_staff_id IS NOT NULL AND published_by_staff_id IS DISTINCT FROM drafted_by_staff_id))");
        DB::statement("CREATE UNIQUE INDEX legal_documents_one_published ON legal_documents (kind) WHERE status = 'published'");
        // A published or retired text is evidence of what people agreed to: it may only move published -> retired.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION legal_documents_frozen() RETURNS trigger AS $$
BEGIN
  IF TG_OP = 'DELETE' AND OLD.status <> 'draft' THEN RAISE EXCEPTION 'published legal documents cannot be deleted'; END IF;
  IF TG_OP = 'UPDATE' AND OLD.status <> 'draft' AND (NEW.title IS DISTINCT FROM OLD.title OR NEW.body IS DISTINCT FROM OLD.body
      OR NEW.version IS DISTINCT FROM OLD.version OR NEW.kind IS DISTINCT FROM OLD.kind
      OR NOT (OLD.status = NEW.status OR (OLD.status = 'published' AND NEW.status = 'retired'))) THEN
    RAISE EXCEPTION 'published legal documents cannot be changed';
  END IF;
  RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
END; $$ LANGUAGE plpgsql;
CREATE TRIGGER legal_documents_frozen BEFORE UPDATE OR DELETE ON legal_documents FOR EACH ROW EXECUTE FUNCTION legal_documents_frozen();
SQL);

        Schema::create('policy_acceptances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('document_id')->constrained('legal_documents')->restrictOnDelete();
            $table->string('kind', 20);
            $table->unsignedInteger('version');
            $table->string('locale', 2);
            $table->string('channel', 10);
            $table->timestamp('accepted_at');
            $table->unique(['user_id', 'document_id']);
        });
        DB::statement("ALTER TABLE policy_acceptances ADD CONSTRAINT policy_acceptances_channel CHECK (channel IN ('app','web'))");

        Schema::create('help_articles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 60)->unique();
            $table->string('audience', 10)->default('all');
            $table->jsonb('title');
            $table->jsonb('body');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('published')->default(false);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE help_articles ADD CONSTRAINT help_articles_audience CHECK (audience IN ('all','customer','provider'))");
        DB::statement("ALTER TABLE help_articles ADD CONSTRAINT help_articles_slug CHECK (slug ~ '^[a-z0-9][a-z0-9-]*$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('policy_acceptances');
        DB::unprepared('DROP TRIGGER IF EXISTS legal_documents_frozen ON legal_documents; DROP FUNCTION IF EXISTS legal_documents_frozen();');
        Schema::dropIfExists('legal_documents');
    }
};
