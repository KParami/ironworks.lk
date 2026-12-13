<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Labour supply, part 3 (IW-100, FR-LAB-02/03/05/08):
 *  - worker details: self-declared certificates (text only, no files until OD-12), work radius, preferred shift, available from;
 *  - request details: shift, urgent, long term, qualifications, what the customer provides (transport, meals, accommodation);
 *  - attendance: entered offline on the device (device time kept, never moved), and an optional check-in location given with
 *    the recorder's consent, kept in its own table so it can be deleted after `labour.location_retention_days`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labour_workers', function (Blueprint $table) {
            $table->jsonb('certificates')->default('[]');
            $table->unsignedSmallInteger('work_radius_km')->nullable();
            $table->string('shift', 5)->default('any');
            $table->date('available_from')->nullable();
        });
        DB::statement("ALTER TABLE labour_workers ADD CONSTRAINT labour_workers_certificates CHECK (jsonb_typeof(certificates) = 'array' AND jsonb_array_length(certificates) <= 10)");
        DB::statement("ALTER TABLE labour_workers ADD CONSTRAINT labour_workers_shift CHECK (shift IN ('day','night','any'))");
        DB::statement('ALTER TABLE labour_workers ADD CONSTRAINT labour_workers_radius CHECK (work_radius_km IS NULL OR work_radius_km BETWEEN 1 AND 300)');

        Schema::table('labour_requests', function (Blueprint $table) {
            $table->string('shift', 5)->default('day');
            $table->boolean('urgent')->default(false);
            $table->boolean('long_term')->default(false);
            $table->string('qualifications', 500)->nullable();
            $table->jsonb('provides')->default('[]');
        });
        DB::statement("ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_shift CHECK (shift IN ('day','night'))");
        DB::statement("ALTER TABLE labour_requests ADD CONSTRAINT labour_requests_provides CHECK (jsonb_typeof(provides) = 'array' AND provides <@ '[\"transport\",\"meals\",\"accommodation\"]'::jsonb)");

        Schema::table('labour_attendance', function (Blueprint $table) {
            $table->boolean('recorded_offline')->default(false);
            $table->timestamp('device_recorded_at')->nullable();
            $table->boolean('location_recorded')->default(false);
        });
        DB::statement('ALTER TABLE labour_attendance ADD CONSTRAINT labour_attendance_offline CHECK (recorded_offline = (device_recorded_at IS NOT NULL))');

        Schema::create('labour_check_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attendance_id')->unique()->constrained('labour_attendance')->cascadeOnDelete();
            $table->decimal('lat', 8, 4);
            $table->decimal('lng', 8, 4);
            $table->unsignedInteger('accuracy_m');
            $table->timestamp('captured_at');
            $table->foreignUuid('consented_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('created_at');
        });
        // Inside Sri Lanka only; accuracy 1 m – 5 km.
        DB::statement('ALTER TABLE labour_check_locations ADD CONSTRAINT labour_check_locations_box CHECK (lat BETWEEN 5.7 AND 10.0 AND lng BETWEEN 79.4 AND 82.1 AND accuracy_m BETWEEN 1 AND 5000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('labour_check_locations');
        DB::statement('ALTER TABLE labour_attendance DROP CONSTRAINT IF EXISTS labour_attendance_offline');
        Schema::table('labour_attendance', function (Blueprint $table) {
            $table->dropColumn(['recorded_offline', 'device_recorded_at', 'location_recorded']);
        });
        DB::statement('ALTER TABLE labour_requests DROP CONSTRAINT IF EXISTS labour_requests_shift');
        DB::statement('ALTER TABLE labour_requests DROP CONSTRAINT IF EXISTS labour_requests_provides');
        Schema::table('labour_requests', function (Blueprint $table) {
            $table->dropColumn(['shift', 'urgent', 'long_term', 'qualifications', 'provides']);
        });
        foreach (['labour_workers_certificates', 'labour_workers_shift', 'labour_workers_radius'] as $c) {
            DB::statement("ALTER TABLE labour_workers DROP CONSTRAINT IF EXISTS {$c}");
        }
        Schema::table('labour_workers', function (Blueprint $table) {
            $table->dropColumn(['certificates', 'work_radius_km', 'shift', 'available_from']);
        });
    }
};
