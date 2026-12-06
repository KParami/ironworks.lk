<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Platform ledger: categories and append-only entries (ADR-019, BOP-07). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('kind', 10);
            $table->jsonb('name');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE ledger_categories ADD CONSTRAINT ledger_categories_kind CHECK (kind IN ('income','expense'))");

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('entry_no', 20)->unique();
            $table->string('kind', 10);
            $table->foreignUuid('category_id')->constrained('ledger_categories')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('LKR');
            $table->date('occurred_on');
            $table->text('description');
            $table->string('counterparty', 160)->nullable();
            $table->string('reference', 80)->nullable();
            $table->string('source_type', 30)->default('manual');
            $table->uuid('source_id')->nullable();
            $table->uuid('reversal_of')->nullable();
            $table->string('status', 20);
            $table->foreignUuid('created_by_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('decided_by_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'occurred_on']);
            $table->index(['kind', 'category_id', 'occurred_on']);
        });
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->foreign('reversal_of')->references('id')->on('ledger_entries')->restrictOnDelete();
        });
        // At most one live reversal per entry; a rejected reversal does not block a new one.
        DB::statement("CREATE UNIQUE INDEX ledger_entries_one_reversal ON ledger_entries (reversal_of) WHERE reversal_of IS NOT NULL AND status <> 'rejected'");
        DB::statement('CREATE SEQUENCE IF NOT EXISTS ledger_entry_number_seq OWNED BY ledger_entries.entry_no');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_kind CHECK (kind IN ('income','expense'))");
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_status CHECK (status IN ('pending_approval','posted','rejected'))");
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_currency CHECK (currency = 'LKR')");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_sign CHECK ((reversal_of IS NULL AND amount > 0) OR (reversal_of IS NOT NULL AND amount < 0))');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_decided CHECK (status = 'pending_approval' OR (decided_at IS NOT NULL))");
        // Below the approval amount an entry posts at once (no decider). Otherwise the decider is never the maker.
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_four_eyes CHECK (decided_by_staff_id IS NULL OR decided_by_staff_id <> created_by_staff_id)');

        // Append-only: no DELETE ever; no UPDATE after posting or rejection (ADR-019).
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION ledger_entries_guard() RETURNS trigger AS $$
BEGIN
  IF TG_OP = 'DELETE' THEN
    RAISE EXCEPTION 'ledger entries cannot be deleted' USING ERRCODE = 'P0001';
  END IF;
  IF OLD.status <> 'pending_approval' THEN
    RAISE EXCEPTION 'posted or rejected ledger entries cannot be changed' USING ERRCODE = 'P0001';
  END IF;
  IF NEW.amount <> OLD.amount OR NEW.kind <> OLD.kind OR NEW.category_id <> OLD.category_id OR NEW.occurred_on <> OLD.occurred_on
     OR NEW.entry_no <> OLD.entry_no OR NEW.created_by_staff_id <> OLD.created_by_staff_id OR NEW.reversal_of IS DISTINCT FROM OLD.reversal_of THEN
    RAISE EXCEPTION 'only the decision of a pending ledger entry can change' USING ERRCODE = 'P0001';
  END IF;
  RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER ledger_entries_no_change BEFORE UPDATE OR DELETE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION ledger_entries_guard();
SQL);

        $now = now();
        $cats = [
            ['subscriptions', 'income', 'Subscriptions', 'දායකත්ව', 'சந்தாக்கள்'],
            ['advertising', 'income', 'Advertising', 'දැන්වීම්', 'விளம்பரம்'],
            ['promotions', 'income', 'Listing promotions', 'දැන්වීම් ප්‍රවර්ධන', 'பட்டியல் விளம்பரங்கள்'],
            ['other_income', 'income', 'Other income', 'වෙනත් ආදායම්', 'பிற வருமானம்'],
            ['hosting', 'expense', 'Hosting and domains', 'Hosting සහ domains', 'Hosting மற்றும் domains'],
            ['sms_email', 'expense', 'SMS and email', 'SMS සහ email', 'SMS மற்றும் மின்னஞ்சல்'],
            ['marketing', 'expense', 'Marketing', 'අලෙවිකරණය', 'சந்தைப்படுத்தல்'],
            ['staff', 'expense', 'Staff and contractors', 'කාර්ය මණ්ඩලය සහ කොන්ත්‍රාත්කරුවන්', 'ஊழியர்களும் ஒப்பந்ததாரர்களும்'],
            ['software', 'expense', 'Software and services', 'මෘදුකාංග සහ සේවා', 'மென்பொருள் மற்றும் சேவைகள்'],
            ['bank_charges', 'expense', 'Bank charges', 'බැංකු ගාස්තු', 'வங்கிக் கட்டணங்கள்'],
            ['taxes_fees', 'expense', 'Taxes and government fees', 'බදු සහ රජයේ ගාස්තු', 'வரிகளும் அரசுக் கட்டணங்களும்'],
            ['other_expense', 'expense', 'Other expenses', 'වෙනත් වියදම්', 'பிற செலவுகள்'],
        ];
        foreach ($cats as [$code, $kind, $en, $si, $ta]) {
            DB::table('ledger_categories')->insert(['id' => (string) Str::uuid(), 'code' => $code, 'kind' => $kind, 'name' => json_encode(['en' => $en, 'si' => $si, 'ta' => $ta], JSON_UNESCAPED_UNICODE), 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_no_change ON ledger_entries; DROP FUNCTION IF EXISTS ledger_entries_guard();');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_categories');
    }
};
