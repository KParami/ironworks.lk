<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Mail\BillingDocumentMail;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Finance\Models\LedgerEntry;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-074 acceptance: gap-free numbers, immutable documents, no double verification, maker-checker, ledger posting. */
class BillingTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private StaffUser $prep;

    private StaffUser $appr;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('ironworks.files.disk'));
        Mail::fake();
        $this->publishConfig(['billing.invoicing_enabled' => true, 'billing.bank_account_number' => '0001112223', 'billing.bank_name' => 'Example Bank', 'company.legal_name' => 'Example Platform (Pvt) Ltd']);
        $this->prep = $this->staff('prep@example.test', [StaffRole::FinancePreparer]);
        $this->appr = $this->staff('appr@example.test', [StaffRole::FinanceApprover]);
    }

    private function staff(string $email, array $roles): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function asStaff(StaffUser $s, bool $stepUp = true): static
    {
        $this->flushSession();
        $now = now()->getTimestamp();
        $session = [Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now];
        if ($stepUp) {
            $session['staff.step_up_at'] = $now;
        }

        return $this->withSession($session);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function invoiceFor(User $u, string $price = '2500.00', array $extra = []): Invoice
    {
        return app(BillingService::class)->issue($this->prep, $u->personalActor, 'advertising', [['description' => 'Home banner, 7 days', 'quantity' => 2, 'unit_price' => $price, 'discount' => '0'] + $extra]);
    }

    private function slip(User $u): StoredFile
    {
        $f = new StoredFile(['owner_actor_id' => $u->personalActor->id, 'uploaded_by_user_id' => $u->id, 'purpose' => 'payment_slip', 'mime' => 'image/jpeg', 'declared_size_bytes' => 4, 'upload_expires_at' => now()]);
        $f->forceFill(['state' => StoredFile::CLEAN, 'storage_key' => 'clean/'.Str::random(8), 'sha256' => str_repeat('c', 64), 'size_bytes' => 4, 'scanned_at' => now()])->save();
        Storage::disk((string) config('ironworks.files.disk'))->put($f->storage_key, 'SLIP');

        return $f;
    }

    public function test_staff_issues_invoice_with_gap_free_number_and_customer_sees_it_with_bank_details(): void
    {
        $u = $this->person('+94700000901', 'Ruwan');
        $this->putJson('/api/v1/billing/profile', ['billing_name' => 'Ruwan Steel Works', 'billing_email' => 'ruwan@example.test', 'address' => "12 Main Street\nGampaha"], $this->h($u))->assertOk();
        $this->asStaff($this->prep)->post(self::ADMIN.'/billing', ['actor_id' => $u->personalActor->id, 'purpose' => 'advertising', 'lines' => [
            ['description' => 'Home banner', 'quantity' => 1, 'unit_price' => '1500.50', 'discount' => '0.50', 'tax_rate' => '0'],
            ['description' => '', 'quantity' => 1, 'unit_price' => '', 'discount' => '0', 'tax_rate' => '0'], // empty row ignored
        ]])->assertRedirect();
        $second = $this->invoiceFor($u);
        $first = Invoice::query()->orderBy('number')->first();
        $year = now('Asia/Colombo')->format('Y');
        $this->assertSame("IW-{$year}-000001", $first->number);
        $this->assertSame("IW-{$year}-000002", $second->number);
        $this->assertSame('1500.00', $first->total);
        $this->assertSame('Ruwan Steel Works', $first->bill_to['billing_name']);
        $this->assertSame('Example Platform (Pvt) Ltd', $first->seller['legal_name']);
        Mail::assertSent(BillingDocumentMail::class, fn ($m) => $m->hasTo('ruwan@example.test') && $m->kind === 'invoice');

        $list = $this->getJson('/api/v1/billing/invoices', $this->h($u))->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->getJson("/api/v1/billing/invoices/{$first->id}", $this->h($u))->assertOk()
            ->assertJsonPath('status', 'issued')->assertJsonPath('payment_instructions.account_number', '0001112223')->assertJsonPath('lines.0.line_total', '1500.00');
        $this->get("/api/v1/billing/invoices/{$first->id}/print", $this->h($u))->assertOk()->assertSee('Ruwan Steel Works')->assertSee('1,500.00');
        // Bank details are not public.
        $this->assertStringNotContainsString('0001112223', (string) $this->getJson('/api/v1/config')->getContent());
    }

    public function test_bank_transfer_below_threshold_confirms_with_receipt_and_ledger_income(): void
    {
        $u = $this->person('+94700000902');
        $inv = $this->invoiceFor($u); // 5000.00
        $slip = $this->slip($u);
        $pid = $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '5000.00', 'paid_on' => now()->toDateString(), 'reference' => 'BOC 778899', 'slip_file_id' => $slip->id], $this->h($u, true))
            ->assertCreated()->assertJsonPath('status', 'submitted')->json('id');
        $this->asStaff($this->prep)->get(self::ADMIN.'/billing/payments')->assertOk()->assertSee('BOC 778899');
        $this->asStaff($this->prep)->get(self::ADMIN."/billing/payments/{$pid}/slip")->assertOk();
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'check', 'ok' => '1'])->assertSessionHas('status', __('admin.billing.payment_ok'));

        $p = Payment::query()->find($pid);
        $this->assertSame('confirmed', $p->status);
        $this->assertMatchesRegularExpression('/^RC-\d{4}-000001$/', $p->receipt_number);
        $this->assertSame('paid', $inv->fresh()->status);
        $entry = LedgerEntry::query()->sole();
        $this->assertSame(['income', '5000.00', 'posted', 'payment'], [$entry->kind, $entry->amount, $entry->status, $entry->source_type]);
        $this->assertSame('advertising', $entry->category->code);
        $this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($u))->assertJsonPath('status', 'paid')->assertJsonPath('payments.0.receipt_number', $p->receipt_number)->assertJsonPath('payment_instructions', null);
    }

    public function test_large_payment_needs_a_second_person_and_partial_payments_add_up(): void
    {
        $u = $this->person('+94700000903');
        $inv = $this->invoiceFor($u, '40000.00'); // 80000.00
        $pid = $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '60000.00', 'paid_on' => now()->toDateString(), 'reference' => 'HNB-1'], $this->h($u, true))->assertCreated()->json('id');
        // Only one open payment per invoice.
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '20000.00', 'paid_on' => now()->toDateString(), 'reference' => 'HNB-2'], $this->h($u, true))
            ->assertStatus(409)->assertJsonPath('error.code', 'billing.payment_open');

        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'check', 'ok' => '1']);
        $this->assertSame('awaiting_approval', Payment::query()->find($pid)->status);
        $this->assertSame(0, LedgerEntry::query()->count());
        $super = $this->staff('super@example.test', [StaffRole::SuperAdmin]);
        // The checker cannot approve (a super admin who checked could not either — here the preparer lacks the permission).
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'approve', 'ok' => '1'])->assertSessionHasErrors();
        $this->asStaff($this->appr, false)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'approve', 'ok' => '1'])->assertRedirect();
        $this->assertSame('awaiting_approval', Payment::query()->find($pid)->status); // step-up needed
        $this->asStaff($this->appr)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'approve', 'ok' => '1'])->assertSessionHas('status', __('admin.billing.payment_ok'));
        $inv->refresh();
        $this->assertSame(['issued', '60000.00'], [$inv->status, $inv->paid_total]);
        $entry = LedgerEntry::query()->sole();
        $this->assertSame([$this->prep->id, $this->appr->id], [$entry->created_by_staff_id, $entry->decided_by_staff_id]);

        // Same bank reference cannot be used again; more than owed is refused.
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '20000.00', 'paid_on' => now()->toDateString(), 'reference' => 'hnb-1'], $this->h($u, true))
            ->assertStatus(409)->assertJsonPath('error.code', 'billing.reference_used');
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '20000.01', 'paid_on' => now()->toDateString(), 'reference' => 'HNB-3'], $this->h($u, true))
            ->assertStatus(422)->assertJsonPath('error.code', 'billing.amount_too_high');
        // Super admin who checks a payment still cannot approve it.
        $p2 = $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'cash_deposit', 'amount' => '20000.00', 'paid_on' => now()->toDateString(), 'reference' => 'DEP-9'], $this->h($u, true))->json('id');
        $this->publishConfig(['billing.invoicing_enabled' => true, 'billing.second_approval_lkr' => 10000]);
        $this->asStaff($super)->post(self::ADMIN."/billing/payments/{$p2}/decide", ['stage' => 'check', 'ok' => '1']);
        $this->asStaff($super)->post(self::ADMIN."/billing/payments/{$p2}/decide", ['stage' => 'approve', 'ok' => '1'])->assertSessionHasErrors(['action' => __('errors.billing.same_person')]);
        $this->asStaff($this->appr)->post(self::ADMIN."/billing/payments/{$p2}/decide", ['stage' => 'approve', 'ok' => '1']);
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame('80000.00', (string) DB::table('ledger_entries')->selectRaw('SUM(amount)::text AS s')->value('s'));
    }

    public function test_rejected_payment_shows_message_and_same_payment_cannot_be_confirmed_twice(): void
    {
        $u = $this->person('+94700000904');
        $inv = $this->invoiceFor($u, '100.00');
        $pid = $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '200.00', 'paid_on' => now()->toDateString(), 'reference' => 'SAMP-1'], $this->h($u, true))->json('id');
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'check', 'ok' => '0'])->assertSessionHasErrors(['action' => __('errors.billing.message_required')]);
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'check', 'ok' => '0', 'message' => 'Not in our bank statement yet'])->assertSessionHas('status', __('admin.billing.payment_rejected'));
        $this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($u))->assertJsonPath('payments.0.status', 'rejected')->assertJsonPath('payments.0.message', 'Not in our bank statement yet');
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'check', 'ok' => '1'])->assertSessionHasErrors(['action' => __('errors.billing.payment_not_waiting')]);
        // A rejected reference may be submitted again (e.g. after the money arrives).
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '200.00', 'paid_on' => now()->toDateString(), 'reference' => 'SAMP-1'], $this->h($u, true))->assertCreated();
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_documents_are_immutable_and_cancellation_uses_a_credit_note(): void
    {
        $u = $this->person('+94700000905');
        $inv = $this->invoiceFor($u);
        foreach ([
            fn () => DB::table('invoices')->where('id', $inv->id)->update(['total' => '1.00', 'subtotal' => '1.00']),
            fn () => DB::table('invoices')->where('id', $inv->id)->delete(),
            fn () => DB::table('invoice_lines')->where('invoice_id', $inv->id)->update(['unit_price' => '1.00']),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('database allowed a change to an issued invoice');
            } catch (QueryException $e) {
                $this->assertStringContainsString('billing documents', $e->getMessage());
            }
        }
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/{$inv->id}/cancel", ['reason' => 'Wrong customer selected'])->assertForbidden();
        $this->asStaff($this->appr)->post(self::ADMIN."/billing/{$inv->id}/cancel", ['reason' => 'Wrong customer selected'])->assertSessionHas('status', __('admin.billing.cancelled'));
        $this->assertSame('cancelled', $inv->fresh()->status);
        $this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($u))->assertJsonPath('credit_note.amount', '5000.00');
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '10.00', 'paid_on' => now()->toDateString(), 'reference' => 'X-1'], $this->h($u, true))
            ->assertStatus(409)->assertJsonPath('error.code', 'billing.not_payable');
    }

    public function test_privacy_permissions_switch_tax_and_languages(): void
    {
        $a = $this->person('+94700000906');
        $b = $this->person('+94700000907');
        $inv = $this->invoiceFor($a);
        $this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($b))->assertNotFound();
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '10.00', 'paid_on' => now()->toDateString(), 'reference' => 'B-1'], $this->h($b, true))->assertNotFound();
        $this->getJson('/api/v1/billing/invoices', $this->as($b) + ['X-Actor-Id' => $a->personalActor->id])->assertNotFound(); // other profile header
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '10.00', 'paid_on' => now()->toDateString(), 'reference' => 'B-2', 'slip_file_id' => $this->slip($b)->id], $this->h($a, true))->assertNotFound();

        $support = $this->staff('support@example.test', [StaffRole::SupportAgent]);
        foreach (['/billing', '/billing/new', '/billing/payments', "/billing/{$inv->id}"] as $path) {
            $this->asStaff($support)->get(self::ADMIN.$path)->assertForbidden();
        }
        $this->asStaff($this->appr)->get(self::ADMIN.'/billing/new')->assertForbidden();

        // Tax lines only when switched on; then rounded half up per line.
        $noTax = $this->invoiceFor($a, '100.00', ['tax_rate' => '18']);
        $this->assertSame('0.00', $noTax->tax_total);
        $this->publishConfig(['billing.invoicing_enabled' => true, 'billing.tax_enabled' => true]);
        $taxed = app(BillingService::class)->issue($this->prep, $a->personalActor, 'other', [['description' => 'Service', 'quantity' => 1, 'unit_price' => '99.99', 'tax_rate' => '18']]);
        $this->assertSame(['18.00', '117.99'], [$taxed->tax_total, $taxed->total]); // 99.99 × 18% = 17.9982 → 18.00

        // Invoicing switched off → refused (fail closed).
        $this->publishConfig(['billing.invoicing_enabled' => false]);
        $this->asStaff($this->prep)->post(self::ADMIN.'/billing', ['actor_id' => $a->personalActor->id, 'purpose' => 'other', 'lines' => [['description' => 'X', 'quantity' => 1, 'unit_price' => '10', 'discount' => '0', 'tax_rate' => '0']]])
            ->assertSessionHasErrors(['action' => __('errors.billing.invoicing_disabled')]);
        foreach (['si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $this->asStaff($this->prep)->get(self::ADMIN."/billing/{$inv->id}?lang={$loc}")->assertOk()->assertSee(__('admin.billing.payments'));
            $this->get("/api/v1/billing/invoices/{$inv->id}/print", $this->h($a) + ['Accept-Language' => $loc])->assertOk()->assertSee(__('billing.invoice', [], $loc));
        }
    }
}
