<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Platform billing: profiles, gap-free invoice numbers, invoices, lines, payments, credit notes (BOP-08, FR-PAY-05/06). */
return new class extends Migration
{
    private const PURPOSES_OLD = "'job_attachment','portfolio','verification_document','chat_attachment','avatar','support_attachment'";

    public function up(): void
    {
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement('ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('.self::PURPOSES_OLD.",'payment_slip'))");

        Schema::create('billing_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_id')->unique()->constrained('actors')->restrictOnDelete();
            $table->string('billing_name', 160);
            $table->string('billing_email', 190)->nullable();
            $table->text('address')->nullable();
            $table->string('tax_id', 40)->nullable();
            $table->timestampsTz();
        });

        // One counter row per document type and year; incremented under a row lock → no gaps, no duplicates.
        Schema::create('document_counters', function (Blueprint $table) {
            $table->string('series', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['series', 'year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 30)->unique();
            $table->foreignUuid('actor_id')->constrained('actors')->restrictOnDelete();
            $table->string('purpose', 20);
            $table->string('status', 20);
            $table->string('currency', 3)->default('LKR');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('discount_total', 14, 2);
            $table->decimal('tax_total', 14, 2);
            $table->decimal('total', 14, 2);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->jsonb('bill_to');
            $table->jsonb('seller');
            $table->text('notes')->nullable();
            $table->string('source_type', 30)->nullable();
            $table->uuid('source_id')->nullable();
            $table->date('issued_on');
            $table->date('due_on');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignUuid('created_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['actor_id', 'issued_on']);
            $table->index(['status', 'due_on']);
        });
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status CHECK (status IN ('issued','paid','cancelled'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_purpose CHECK (purpose IN ('subscription','advertising','promotion','other'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_currency CHECK (currency = 'LKR')");
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_amounts CHECK (subtotal >= 0 AND discount_total >= 0 AND tax_total >= 0 AND total > 0 AND paid_total >= 0 AND total = subtotal - discount_total + tax_total AND paid_total <= total)');

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 300);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 14, 2);
            $table->decimal('discount', 14, 2);
            $table->decimal('tax_rate', 5, 2);
            $table->decimal('tax_amount', 14, 2);
            $table->decimal('line_total', 14, 2);
        });
        DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_amounts CHECK (quantity > 0 AND unit_price >= 0 AND discount >= 0 AND tax_rate >= 0 AND tax_rate <= 100 AND tax_amount >= 0 AND line_total >= 0)');

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 14, 2);
            $table->date('paid_on');
            $table->string('reference', 80);
            $table->foreignUuid('slip_file_id')->nullable()->unique()->constrained('files')->restrictOnDelete();
            $table->string('status', 20);
            $table->foreignUuid('submitted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('checked_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('checked_at')->nullable();
            $table->foreignUuid('approved_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->text('staff_note')->nullable();
            $table->text('message_to_payer')->nullable();
            $table->string('receipt_number', 30)->nullable()->unique();
            $table->foreignUuid('ledger_entry_id')->nullable()->constrained('ledger_entries')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method CHECK (method IN ('bank_transfer','cash_deposit','cash','gateway'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status CHECK (status IN ('submitted','awaiting_approval','confirmed','rejected'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount CHECK (amount > 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_four_eyes CHECK (approved_by_staff_id IS NULL OR approved_by_staff_id <> checked_by_staff_id)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_confirmed CHECK (status <> 'confirmed' OR (receipt_number IS NOT NULL AND checked_by_staff_id IS NOT NULL))");
        // One open payment per invoice; the same bank reference cannot pay twice.
        DB::statement("CREATE UNIQUE INDEX payments_one_open ON payments (invoice_id) WHERE status IN ('submitted','awaiting_approval')");
        DB::statement("CREATE UNIQUE INDEX payments_reference_once ON payments (method, lower(reference)) WHERE status <> 'rejected'");

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 30)->unique();
            $table->foreignUuid('invoice_id')->unique()->constrained('invoices')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->text('reason');
            $table->foreignUuid('created_by_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('created_at');
        });
        DB::statement('ALTER TABLE credit_notes ADD CONSTRAINT credit_notes_amount CHECK (amount > 0)');

        // Issued billing documents never change their money or number (corrections by credit note).
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION invoices_guard() RETURNS trigger AS $$
BEGIN
  IF TG_OP = 'DELETE' THEN
    RAISE EXCEPTION 'billing documents cannot be deleted' USING ERRCODE = 'P0001';
  END IF;
  IF NEW.number <> OLD.number OR NEW.total <> OLD.total OR NEW.subtotal <> OLD.subtotal OR NEW.tax_total <> OLD.tax_total
     OR NEW.discount_total <> OLD.discount_total OR NEW.actor_id <> OLD.actor_id OR NEW.bill_to <> OLD.bill_to OR NEW.seller <> OLD.seller
     OR NEW.issued_on <> OLD.issued_on THEN
    RAISE EXCEPTION 'billing documents cannot be changed' USING ERRCODE = 'P0001';
  END IF;
  RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER invoices_no_change BEFORE UPDATE OR DELETE ON invoices FOR EACH ROW EXECUTE FUNCTION invoices_guard();
CREATE OR REPLACE FUNCTION billing_rows_no_change() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'billing documents cannot be changed' USING ERRCODE = 'P0001';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER invoice_lines_no_change BEFORE UPDATE OR DELETE ON invoice_lines FOR EACH ROW EXECUTE FUNCTION billing_rows_no_change();
CREATE TRIGGER credit_notes_no_change BEFORE UPDATE OR DELETE ON credit_notes FOR EACH ROW EXECUTE FUNCTION billing_rows_no_change();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS credit_notes_no_change ON credit_notes; DROP TRIGGER IF EXISTS invoice_lines_no_change ON invoice_lines; DROP TRIGGER IF EXISTS invoices_no_change ON invoices; DROP FUNCTION IF EXISTS billing_rows_no_change(); DROP FUNCTION IF EXISTS invoices_guard();');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('document_counters');
        Schema::dropIfExists('billing_profiles');
        DB::statement("DELETE FROM files WHERE purpose = 'payment_slip'");
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement('ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('.self::PURPOSES_OLD.'))');
    }
};
