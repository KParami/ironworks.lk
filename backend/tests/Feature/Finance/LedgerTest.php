<?php

namespace Tests\Feature\Finance;

use App\Domain\Finance\Models\LedgerCategory;
use App\Domain\Finance\Models\LedgerEntry;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\TestCase;

/** IW-073 acceptance (ADR-019): DB refuses edits; reversal nets to zero; maker-checker; exact totals. */
class LedgerTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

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

    private function cat(string $code): string
    {
        return LedgerCategory::query()->where('code', $code)->value('id');
    }

    private function record(StaffUser $s, string $kind, string $code, string $amount, string $desc = 'Banner for Lanka Steel'): TestResponse
    {
        return $this->asStaff($s)->post(self::ADMIN.'/finance', ['kind' => $kind, 'category_id' => $this->cat($code), 'amount' => $amount, 'occurred_on' => now('Asia/Colombo')->toDateString(), 'description' => $desc, 'reference' => 'BANK-REF-1']);
    }

    public function test_small_entries_post_at_once_and_totals_are_exact(): void
    {
        $prep = $this->staff('prep@example.test', [StaffRole::FinancePreparer]);
        $this->record($prep, 'income', 'advertising', '0.10')->assertRedirect();
        $this->record($prep, 'income', 'advertising', '0.20');
        $this->record($prep, 'income', 'subscriptions', '2500');
        $this->record($prep, 'expense', 'hosting', '1200.55');
        $this->assertSame(4, LedgerEntry::query()->where('status', 'posted')->count());

        $page = $this->asStaff($prep)->get(self::ADMIN.'/finance')->assertOk();
        $page->assertSee('2,500.30')->assertSee('1,200.55')->assertSee('1,299.75'); // income, expense, net
        $this->assertDatabaseHas('audit_events', ['action' => 'ledger.recorded', 'actor_id' => $prep->id]);
    }

    public function test_large_entries_need_a_different_approver(): void
    {
        $prep = $this->staff('prep@example.test', [StaffRole::FinancePreparer]);
        $appr = $this->staff('appr@example.test', [StaffRole::FinanceApprover]);
        $both = $this->staff('super@example.test', [StaffRole::SuperAdmin]);
        $this->record($prep, 'income', 'advertising', '50000.00')->assertSessionHas('status', __('admin.finance.recorded_pending_approval'));
        $entry = LedgerEntry::query()->sole();
        $this->assertSame('pending_approval', $entry->status);

        // Preparer cannot approve; nobody approves their own entry (even a super admin).
        $this->asStaff($prep)->post(self::ADMIN."/finance/{$entry->id}/decide", ['decision' => 'approve'])->assertForbidden();
        $this->record($both, 'expense', 'staff', '75000');
        $own = LedgerEntry::query()->where('created_by_staff_id', $both->id)->sole();
        $this->asStaff($both)->post(self::ADMIN."/finance/{$own->id}/decide", ['decision' => 'approve'])
            ->assertSessionHasErrors(['action' => __('errors.ledger.self_approval')]);
        // Step-up required.
        $this->asStaff($appr, false)->post(self::ADMIN."/finance/{$entry->id}/decide", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('pending_approval', $entry->fresh()->status);

        $this->asStaff($appr)->post(self::ADMIN."/finance/{$entry->id}/decide", ['decision' => 'approve', 'note' => 'Matched bank statement'])
            ->assertSessionHas('status', __('admin.finance.decided_approve'));
        $this->assertSame('posted', $entry->fresh()->status);
        $this->assertSame($appr->id, $entry->fresh()->decided_by_staff_id);
        $this->asStaff($appr)->post(self::ADMIN."/finance/{$own->id}/decide", ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->asStaff($appr)->post(self::ADMIN."/finance/{$own->id}/decide", ['decision' => 'reject', 'note' => 'No invoice attached'])->assertSessionHas('status', __('admin.finance.decided_reject'));
    }

    public function test_database_refuses_edits_and_deletes(): void
    {
        $prep = $this->staff('prep@example.test', [StaffRole::FinancePreparer]);
        $this->record($prep, 'income', 'advertising', '1000');
        $entry = LedgerEntry::query()->sole();
        foreach ([
            fn () => DB::table('ledger_entries')->where('id', $entry->id)->update(['amount' => '1.00']),
            fn () => DB::table('ledger_entries')->where('id', $entry->id)->update(['description' => 'changed']),
            fn () => DB::table('ledger_entries')->where('id', $entry->id)->delete(),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('database allowed a change to a posted entry');
            } catch (QueryException $e) {
                $this->assertStringContainsString('ledger entries', $e->getMessage());
            }
        }
        $this->assertSame('1000.00', $entry->fresh()->amount);
    }

    public function test_reversal_nets_to_zero_and_only_once(): void
    {
        $prep = $this->staff('prep@example.test', [StaffRole::FinancePreparer]);
        $this->record($prep, 'income', 'advertising', '4999.99');
        $orig = LedgerEntry::query()->sole();
        $this->asStaff($prep)->post(self::ADMIN."/finance/{$orig->id}/reverse", ['reason' => 'Entered for the wrong month'])->assertRedirect();
        $rev = LedgerEntry::query()->where('reversal_of', $orig->id)->sole();
        $this->assertSame('-4999.99', $rev->amount);
        $this->assertSame('posted', $rev->status);
        $this->asStaff($prep)->post(self::ADMIN."/finance/{$orig->id}/reverse", ['reason' => 'Entered for the wrong month'])
            ->assertSessionHasErrors(['action' => __('errors.ledger.already_reversed')]);
        $this->asStaff($prep)->post(self::ADMIN."/finance/{$rev->id}/reverse", ['reason' => 'Reverse the reversal please'])
            ->assertSessionHasErrors(['action' => __('errors.ledger.not_reversible')]);
        $this->asStaff($prep)->get(self::ADMIN.'/finance')->assertSee('LKR 0.00');
        $this->assertSame('0.00', (string) DB::table('ledger_entries')->where('status', 'posted')->selectRaw('SUM(amount)::text AS s')->value('s'));
    }

    public function test_permissions_validation_csv_and_languages(): void
    {
        $prep = $this->staff('prep@example.test', [StaffRole::FinancePreparer]);
        $appr = $this->staff('appr@example.test', [StaffRole::FinanceApprover]);
        $support = $this->staff('support@example.test', [StaffRole::SupportAgent]);
        foreach (['/finance', '/finance/new', '/finance/categories', '/finance/export.csv'] as $path) {
            $this->asStaff($support)->get(self::ADMIN.$path)->assertForbidden();
        }
        $this->asStaff($appr)->get(self::ADMIN.'/finance/new')->assertForbidden(); // approvers do not record
        $this->record($prep, 'income', 'hosting', '100')->assertSessionHasErrors(['action' => __('errors.ledger.invalid_category')]); // expense category for income
        $this->record($prep, 'income', 'advertising', '12.345')->assertSessionHasErrors('amount');
        $this->record($prep, 'income', 'advertising', '0')->assertSessionHasErrors(['action' => __('errors.ledger.invalid_amount')]);
        $this->asStaff($prep)->post(self::ADMIN.'/finance', ['kind' => 'income', 'category_id' => $this->cat('advertising'), 'amount' => '10', 'occurred_on' => now()->addDays(3)->toDateString(), 'description' => 'Future'])
            ->assertSessionHasErrors(['action' => __('errors.ledger.invalid_date')]);

        $this->record($prep, 'income', 'advertising', '300', '=HYPERLINK("http://evil")');
        $csv = $this->asStaff($appr)->get(self::ADMIN.'/finance/export.csv')->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $body); // neutralised formula
        $this->assertStringContainsString('300.00', $body);
        $this->assertDatabaseHas('audit_events', ['action' => 'ledger.exported', 'actor_id' => $appr->id]);

        // Categories: approver adds one in three languages; preparer cannot.
        $this->asStaff($prep)->post(self::ADMIN.'/finance/categories', ['code' => 'grants', 'kind' => 'income', 'name' => ['en' => 'Grants', 'si' => 'ප්‍රදාන', 'ta' => 'மானியங்கள்']])->assertForbidden();
        $this->asStaff($appr)->post(self::ADMIN.'/finance/categories', ['code' => 'grants', 'kind' => 'income', 'name' => ['en' => 'Grants', 'si' => 'ප්‍රදාන', 'ta' => 'மானியங்கள்']])
            ->assertSessionHas('status', __('admin.finance.category_saved'));
        foreach (['si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $this->asStaff($prep)->get(self::ADMIN.'/finance?lang='.$loc)->assertOk()->assertSee(__('admin.finance.net'));
        }
    }
}
