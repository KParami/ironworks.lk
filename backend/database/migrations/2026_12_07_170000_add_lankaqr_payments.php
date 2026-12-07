<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** LankaQR payments: method + the bank's merchant QR image under maker-checker (IW-072). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_method');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method CHECK (method IN ('bank_transfer','cash_deposit','cash','lankaqr','gateway'))");

        Schema::create('payment_qr_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('storage_key', 200);
            $table->string('sha256', 64);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->foreignUuid('uploaded_by_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('decided_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE payment_qr_codes ADD CONSTRAINT payment_qr_codes_status CHECK (status IN ('pending','active','rejected','retired'))");
        // Swapping the QR could redirect customers' money: the approver is never the uploader.
        DB::statement('ALTER TABLE payment_qr_codes ADD CONSTRAINT payment_qr_codes_four_eyes CHECK (decided_by_staff_id IS NULL OR decided_by_staff_id <> uploaded_by_staff_id)');
        DB::statement("CREATE UNIQUE INDEX payment_qr_codes_one_active ON payment_qr_codes ((status)) WHERE status = 'active'");
        DB::statement("CREATE UNIQUE INDEX payment_qr_codes_one_pending ON payment_qr_codes ((status)) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_qr_codes');
        DB::statement("DELETE FROM payments WHERE method = 'lankaqr'");
        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_method');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method CHECK (method IN ('bank_transfer','cash_deposit','cash','gateway'))");
    }
};
