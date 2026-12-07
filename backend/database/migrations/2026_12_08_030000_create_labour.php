<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IW-092 (FR-LAB-01…08, DATA-04): labour supply, part 1.
 *  - labour_workers: workers a labour provider can send (records without their own login; NIC/phone are NOT stored here).
 *  - labour_requests / labour_offers (+ offer_workers): customer asks for skills × quantity for dates; providers offer
 *    named workers and day rates; the customer accepts one offer.
 *  - labour_assignments: a worker is committed to a request for a date range. EXCLUDE constraint: one worker can never
 *    be committed to two overlapping assignments.
 *  - labour_attendance: one row per worker per day, recorded by the provider, confirmed or disputed by the customer;
 *    original times kept; overtime requested and approved separately. Timesheets are calculated from confirmed rows.
 * Payment for labour is between customer and provider; the platform never holds it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('labour_workers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('name', 80);
            $table->jsonb('skills');
            $table->unsignedSmallInteger('experience_years')->default(0);
            $table->string('district', 5);
            $table->decimal('day_rate', 14, 2);
            $table->decimal('overtime_rate', 14, 2)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index('actor_id');
        });
        DB::statement("ALTER TABLE labour_workers ADD CONSTRAINT labour_workers_district CHECK (district ~ '^LK-[0-9]{2}$')");
        DB::statement('ALTER TABLE labour_workers ADD CONSTRAINT labour_workers_rates CHECK (day_rate > 0 AND (overtime_rate IS NULL OR overtime_rate > 0) AND experience_years <= 60)');
        DB::statement("ALTER TABLE labour_workers ADD CONSTRAINT labour_workers_skills CHECK (jsonb_typeof(skills) = 'array' AND jsonb_array_length(skills) BETWEEN 1 AND 10)");

        Schema::create('labour_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('customer_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->string('source_locale', 2);
            $table->jsonb('positions');
            $table->string('district', 5);
            $table->string('area', 60)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('hours', 40);
            $table->string('facilities', 500)->nullable();
            $table->string('safety', 500)->nullable();
            $table->decimal('budget_day_rate', 14, 2)->nullable();
            $table->string('status', 10)->default('open');
            $table->timestamp('expires_at');
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 300)->nullable();
            $table->timestamps();
            $table->index(['status', 'district']);
            $table->index('customer_actor_id');
        });
        DB::statement("ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_status CHECK (status IN ('open','awarded','cancelled','expired','completed'))");
        DB::statement('ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_dates CHECK (start_date <= end_date)');
        DB::statement("ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_district CHECK (district ~ '^LK-[0-9]{2}$')");
        DB::statement("ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_positions CHECK (jsonb_typeof(positions) = 'array' AND jsonb_array_length(positions) BETWEEN 1 AND 10)");
        DB::statement("ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_locale CHECK (source_locale IN ('en','si','ta'))");
        DB::statement('ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_hidden CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL))');

        Schema::create('labour_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('labour_requests')->restrictOnDelete();
            $table->foreignUuid('provider_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('day_total', 14, 2);
            $table->decimal('total', 14, 2);
            $table->string('terms', 1000)->nullable();
            $table->date('valid_until');
            $table->string('status', 10)->default('active');
            $table->timestamps();
            $table->unique(['request_id', 'provider_actor_id']);
        });
        DB::statement("ALTER TABLE labour_offers ADD CONSTRAINT labour_offers_status CHECK (status IN ('active','accepted','declined','withdrawn'))");
        DB::statement('ALTER TABLE labour_offers ADD CONSTRAINT labour_offers_money CHECK (day_total > 0 AND total >= day_total)');
        DB::statement("CREATE UNIQUE INDEX labour_offers_one_accepted ON labour_offers (request_id) WHERE status = 'accepted'");

        Schema::create('labour_offer_workers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('offer_id')->constrained('labour_offers')->cascadeOnDelete();
            $table->foreignUuid('worker_id')->constrained('labour_workers')->restrictOnDelete();
            $table->string('skill', 5);
            $table->decimal('day_rate', 14, 2);
            $table->timestamps();
            $table->unique(['offer_id', 'worker_id']);
        });
        DB::statement('ALTER TABLE labour_offer_workers ADD CONSTRAINT labour_offer_workers_rate CHECK (day_rate > 0)');

        Schema::create('labour_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('labour_requests')->restrictOnDelete();
            $table->foreignUuid('offer_id')->constrained('labour_offers')->restrictOnDelete();
            $table->foreignUuid('worker_id')->constrained('labour_workers')->restrictOnDelete();
            $table->string('skill', 5);
            $table->decimal('day_rate', 14, 2);
            $table->decimal('overtime_rate', 14, 2)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 300)->nullable();
            $table->timestamps();
            $table->index('request_id');
        });
        DB::statement('ALTER TABLE labour_assignments ADD CONSTRAINT labour_assignments_dates CHECK (start_date <= end_date AND day_rate > 0)');
        // One worker, never two overlapping live commitments (FR-LAB-04).
        DB::statement("ALTER TABLE labour_assignments ADD CONSTRAINT labour_assignments_no_overlap EXCLUDE USING gist (worker_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE (released_at IS NULL)");

        Schema::create('labour_attendance', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('labour_assignments')->restrictOnDelete();
            $table->date('work_date');
            $table->string('status', 12);
            $table->string('check_in', 5)->nullable();
            $table->string('check_out', 5)->nullable();
            $table->decimal('overtime_hours', 5, 2)->default(0);
            $table->boolean('overtime_approved')->default(false);
            $table->string('note', 300)->nullable();
            $table->foreignUuid('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review', 10)->default('pending');
            $table->string('customer_note', 300)->nullable();
            $table->unsignedSmallInteger('revision')->default(1);
            $table->jsonb('history');
            $table->timestamps();
            $table->unique(['assignment_id', 'work_date']);
        });
        DB::statement("ALTER TABLE labour_attendance ADD CONSTRAINT labour_attendance_status CHECK (status IN ('present','late','absent','half_day','left_early'))");
        DB::statement("ALTER TABLE labour_attendance ADD CONSTRAINT labour_attendance_review CHECK (review IN ('pending','confirmed','disputed'))");
        DB::statement("ALTER TABLE labour_attendance ADD CONSTRAINT labour_attendance_times CHECK ((check_in IS NULL OR check_in ~ '^([01][0-9]|2[0-3]):[0-5][0-9]$') AND (check_out IS NULL OR check_out ~ '^([01][0-9]|2[0-3]):[0-5][0-9]$'))");
        DB::statement('ALTER TABLE labour_attendance ADD CONSTRAINT labour_attendance_ot CHECK (overtime_hours >= 0 AND overtime_hours <= 12 AND (overtime_hours > 0 OR NOT overtime_approved))');

        Schema::create('labour_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('offer_id')->constrained('labour_offers')->cascadeOnDelete();
            $table->foreignUuid('sender_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['offer_id', 'created_at']);
        });
        DB::statement('ALTER TABLE labour_messages ADD CONSTRAINT labour_messages_body CHECK (length(body) BETWEEN 1 AND 2000)');

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM notifications WHERE kind LIKE 'labour\\_%'");
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message'))");
        foreach (['labour_messages', 'labour_attendance', 'labour_assignments', 'labour_offer_workers', 'labour_offers', 'labour_requests', 'labour_workers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
