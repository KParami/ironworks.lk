<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employment vacancies, part 1 (IW-094; WORK5-01/02/04). Behind its own `employment` module switch (off; OD-14).
 * - worker_profiles: a person's WORKER profile (no NIC, no CV file yet — OD-12).
 * - job_vacancies: EMPLOYER vacancies (approximate workplace only); no application fees.
 * - job_applications: one per worker per vacancy; the profile data the worker chose to share is copied at apply time.
 * - job_application_events (timeline) and job_messages.
 * Employment contracts and payroll are out of scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->unique()->constrained('actors')->cascadeOnDelete();
            $table->string('headline', 120);
            $table->jsonb('skills')->default('[]');
            $table->unsignedSmallInteger('experience_years')->nullable();
            $table->string('qualifications', 1000)->nullable();
            $table->jsonb('languages')->default('[]');
            $table->date('available_from')->nullable();
            $table->jsonb('districts')->default('[]');
            $table->jsonb('job_types')->default('[]');
            $table->string('about', 1000)->nullable();
            $table->boolean('alerts')->default(true);
            $table->timestamps();
        });

        Schema::create('job_vacancies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('employer_actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('title', 120);
            $table->text('duties');
            $table->string('source_locale', 2);
            $table->jsonb('skills')->default('[]');
            $table->string('district', 5);
            $table->string('town', 60);
            $table->string('work_type', 10);         // on_site | field | mixed
            $table->string('shift', 10);             // day | night | rotating | flexible
            $table->string('employment_type', 12);   // full_time | part_time | contract | temporary
            $table->decimal('pay_min', 14, 2)->nullable();
            $table->decimal('pay_max', 14, 2)->nullable();
            $table->string('pay_basis', 10);         // hour | day | month | negotiable
            $table->unsignedSmallInteger('openings')->default(1);
            $table->string('requirements', 2000)->nullable();
            $table->string('safety', 1000)->nullable();
            $table->string('benefits', 1000)->nullable();
            $table->string('status', 10)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('no_fee_confirmed_at')->nullable();
            $table->string('staff_note', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'district']);
            $table->index('employer_actor_id');
        });
        DB::statement("ALTER TABLE job_vacancies ADD CONSTRAINT job_vacancies_enums CHECK (work_type IN ('on_site','field','mixed') AND shift IN ('day','night','rotating','flexible') AND employment_type IN ('full_time','part_time','contract','temporary') AND status IN ('draft','published','paused','closed','expired'))");
        DB::statement("ALTER TABLE job_vacancies ADD CONSTRAINT job_vacancies_pay CHECK (pay_basis IN ('hour','day','month','negotiable') AND (pay_basis = 'negotiable' OR (pay_min IS NOT NULL AND pay_min > 0)) AND (pay_max IS NULL OR pay_min IS NULL OR pay_max >= pay_min))");
        DB::statement("ALTER TABLE job_vacancies ADD CONSTRAINT job_vacancies_district CHECK (district ~ '^LK-[0-9]{2}$' AND source_locale IN ('en','si','ta') AND openings BETWEEN 1 AND 500)");
        DB::statement("ALTER TABLE job_vacancies ADD CONSTRAINT job_vacancies_published CHECK (status = 'draft' OR no_fee_confirmed_at IS NOT NULL)");

        Schema::create('job_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('vacancy_id')->constrained('job_vacancies')->restrictOnDelete();
            $table->foreignUuid('worker_actor_id')->constrained('actors')->restrictOnDelete();
            $table->jsonb('shared');                 // profile fields the worker chose to share, copied at apply time
            $table->string('note', 2000)->nullable();
            $table->string('status', 12)->default('submitted');
            $table->timestamps();
            $table->unique(['vacancy_id', 'worker_actor_id']);
            $table->index(['vacancy_id', 'status']);
        });
        DB::statement("ALTER TABLE job_applications ADD CONSTRAINT job_applications_status CHECK (status IN ('submitted','viewed','shortlisted','interview','offer','accepted','rejected','withdrawn'))");

        Schema::create('job_application_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->string('status', 12);
            $table->string('side', 8);               // worker | employer | system
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at');
            $table->index(['application_id', 'created_at']);
        });

        Schema::create('job_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignUuid('sender_actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('body', 2000);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['application_id', 'created_at']);
        });

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message','lease_update','job_match','job_application','job_update','job_message'))");
    }

    public function down(): void
    {
        DB::table('notifications')->whereIn('kind', ['job_match', 'job_application', 'job_update', 'job_message'])->delete();
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_kind');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_kind CHECK (kind IN ('new_request','new_quote','quote_accepted','quote_declined','new_message','new_review','review_reply','rental_request','rental_update','rental_message','material_order','material_update','material_message','labour_request','labour_offer','labour_update','labour_message','property_inquiry','property_update','property_message','lease_update'))");
        foreach (['job_messages', 'job_application_events', 'job_applications', 'job_vacancies', 'worker_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
