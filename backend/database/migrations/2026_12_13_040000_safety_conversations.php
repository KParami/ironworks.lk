<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Report and block part 2 (IW-096): provider profiles and conversations can be reported; a reporter may attach the
 * latest messages of a conversation they take part in (consented evidence for staff, at most 20 messages).
 */
return new class extends Migration
{
    private const OLD = "'actor','rental_item','material_product','property_listing','job_vacancy','service_request','labour_request','review'";

    public function up(): void
    {
        DB::statement('ALTER TABLE safety_reports ADD COLUMN evidence jsonb NULL');
        DB::statement('ALTER TABLE safety_reports DROP CONSTRAINT safety_reports_target');
        DB::statement('ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_target CHECK (target_type IN ('.self::OLD.",'provider_profile','conversation'))");
        DB::statement("ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_evidence CHECK (evidence IS NULL OR (target_type = 'conversation' AND jsonb_typeof(evidence) = 'array' AND jsonb_array_length(evidence) <= 20))");
    }

    public function down(): void
    {
        if (DB::table('safety_reports')->whereIn('target_type', ['provider_profile', 'conversation'])->exists()) {
            throw new RuntimeException('Reports on provider profiles or conversations exist; export them before rolling back IW-096.');
        }
        DB::statement('ALTER TABLE safety_reports DROP CONSTRAINT safety_reports_evidence');
        DB::statement('ALTER TABLE safety_reports DROP CONSTRAINT safety_reports_target');
        DB::statement('ALTER TABLE safety_reports ADD CONSTRAINT safety_reports_target CHECK (target_type IN ('.self::OLD.'))');
        DB::statement('ALTER TABLE safety_reports DROP COLUMN evidence');
    }
};
