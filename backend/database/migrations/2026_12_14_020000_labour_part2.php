<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Labour supply, part 2 (IW-099, FR-LAB-04/05/07):
 *  - partial fulfilment: a request may accept several offers until each skill's quantity is filled (the one-accepted
 *    index is dropped; the service checks quantities under a lock);
 *  - daily site check-in code (stored only as a keyed hash) and a "confirmed with site code" mark on attendance;
 *  - change requests on an assignment: worker replacement and extension (the other side approves) and removal;
 *  - safety incidents reported by either side.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS labour_offers_one_accepted');

        Schema::table('labour_attendance', function (Blueprint $table) {
            $table->boolean('site_code_verified')->default(false);
        });

        Schema::create('labour_site_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('labour_requests')->cascadeOnDelete();
            $table->date('work_date');
            $table->string('code_hash', 64);
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamps();
            $table->unique(['request_id', 'work_date']);
        });

        Schema::create('labour_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('labour_requests')->restrictOnDelete();
            $table->foreignUuid('assignment_id')->constrained('labour_assignments')->restrictOnDelete();
            $table->string('kind', 12);                                     // replacement | extension | removal
            $table->string('proposed_by', 10);                              // customer | provider
            $table->foreignUuid('proposed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('new_worker_id')->nullable()->constrained('labour_workers')->restrictOnDelete();
            $table->date('from_date')->nullable();
            $table->date('new_end_date')->nullable();
            $table->string('reason', 500);
            $table->string('status', 10)->default('pending');               // pending | approved | declined | cancelled
            $table->foreignUuid('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_note', 300)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('new_assignment_id')->nullable()->constrained('labour_assignments')->nullOnDelete();
            $table->timestamps();
            $table->index(['request_id', 'status']);
        });
        DB::statement("ALTER TABLE labour_changes ADD CONSTRAINT labour_changes_kind CHECK (kind IN ('replacement','extension','removal'))");
        DB::statement("ALTER TABLE labour_changes ADD CONSTRAINT labour_changes_side CHECK (proposed_by IN ('customer','provider'))");
        DB::statement("ALTER TABLE labour_changes ADD CONSTRAINT labour_changes_status CHECK (status IN ('pending','approved','declined','cancelled'))");
        DB::statement("ALTER TABLE labour_changes ADD CONSTRAINT labour_changes_fields CHECK ((kind <> 'replacement' OR (new_worker_id IS NOT NULL AND from_date IS NOT NULL)) AND (kind <> 'extension' OR new_end_date IS NOT NULL))");
        DB::statement("ALTER TABLE labour_changes ADD CONSTRAINT labour_changes_decided CHECK ((status = 'pending') = (decided_at IS NULL))");
        // One open change per assignment at a time.
        DB::statement("CREATE UNIQUE INDEX labour_changes_one_pending ON labour_changes (assignment_id) WHERE status = 'pending'");

        Schema::create('labour_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('labour_requests')->restrictOnDelete();
            $table->foreignUuid('reported_by_actor_id')->constrained('actors')->restrictOnDelete();
            $table->foreignUuid('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('side', 10);
            $table->string('kind', 20);
            $table->date('occurred_on');
            $table->text('description');
            $table->string('action_taken', 1000)->nullable();
            $table->timestamp('created_at');
            $table->index(['request_id', 'created_at']);
        });
        DB::statement("ALTER TABLE labour_incidents ADD CONSTRAINT labour_incidents_kind CHECK (kind IN ('injury','near_miss','unsafe_condition','property_damage','other'))");
        DB::statement("ALTER TABLE labour_incidents ADD CONSTRAINT labour_incidents_side CHECK (side IN ('customer','provider'))");
        DB::statement('ALTER TABLE labour_incidents ADD CONSTRAINT labour_incidents_text CHECK (length(description) BETWEEN 10 AND 3000)');
    }

    public function down(): void
    {
        if (DB::selectOne("SELECT 1 AS x FROM labour_offers WHERE status = 'accepted' GROUP BY request_id HAVING count(*) > 1 LIMIT 1") !== null) {
            throw new RuntimeException('Some labour requests have several accepted offers (partial fulfilment); resolve them before rolling back IW-099.');
        }
        Schema::dropIfExists('labour_incidents');
        Schema::dropIfExists('labour_changes');
        Schema::dropIfExists('labour_site_codes');
        Schema::table('labour_attendance', fn (Blueprint $t) => $t->dropColumn('site_code_verified'));
        DB::statement("CREATE UNIQUE INDEX labour_offers_one_accepted ON labour_offers (request_id) WHERE status = 'accepted'");
    }
};
