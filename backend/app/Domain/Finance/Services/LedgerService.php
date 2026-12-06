<?php

namespace App\Domain\Finance\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Finance\Models\LedgerCategory;
use App\Domain\Finance\Models\LedgerEntry;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Platform ledger (ADR-019, BOP-07). Append-only; corrections by reversal; maker-checker at or above
 * `billing.second_approval_lkr`. Totals are computed in the database on numeric values (exact).
 */
class LedgerService
{
    public function __construct(private readonly AuditLog $audit, private readonly ConfigService $config) {}

    /** @param array{kind: string, category_id: string, amount: string, occurred_on: string, description: string, counterparty?: ?string, reference?: ?string} $data */
    public function record(StaffUser $staff, array $data): LedgerEntry
    {
        $this->require($staff, StaffPermission::FinancePrepare);
        $category = LedgerCategory::query()->where('active', true)->find($data['category_id']) ?? throw new DomainException('ledger.invalid_category', 422);
        if ($category->kind !== $data['kind']) {
            throw new DomainException('ledger.invalid_category', 422);
        }
        $cents = $this->positiveCents($data['amount']);
        $date = Carbon::createFromFormat('Y-m-d', $data['occurred_on'], 'Asia/Colombo');
        if ($date === false || $date->gt(now('Asia/Colombo')->endOfDay()) || $date->lt(now('Asia/Colombo')->subYears(2))) {
            throw new DomainException('ledger.invalid_date', 422);
        }

        return DB::transaction(function () use ($staff, $data, $category, $cents) {
            $entry = $this->newEntry($staff, $data['kind'], $category->id, $cents, $data['occurred_on'], $data['description'], $data['counterparty'] ?? null, $data['reference'] ?? null, null);
            $this->audit->record('ledger.recorded', $staff, $entry, ['entry_no' => $entry->entry_no, 'kind' => $entry->kind, 'amount' => $entry->amount, 'status' => $entry->status]);

            return $entry;
        });
    }

    public function approve(StaffUser $staff, string $entryId, ?string $note): LedgerEntry
    {
        return $this->decide($staff, $entryId, 'posted', $note);
    }

    public function reject(StaffUser $staff, string $entryId, string $note): LedgerEntry
    {
        return $this->decide($staff, $entryId, 'rejected', $note);
    }

    /** Correct a posted entry: a new, negative entry linked to it. The original never changes. */
    public function reverse(StaffUser $staff, string $entryId, string $reason): LedgerEntry
    {
        $this->require($staff, StaffPermission::FinancePrepare);

        return DB::transaction(function () use ($staff, $entryId, $reason) {
            $orig = LedgerEntry::query()->lockForUpdate()->find($entryId) ?? throw new DomainException('not_found', 404);
            if ($orig->status !== 'posted' || $orig->reversal_of !== null) {
                throw new DomainException('ledger.not_reversible', 409);
            }
            if (LedgerEntry::query()->where('reversal_of', $orig->id)->whereIn('status', ['pending_approval', 'posted'])->exists()) {
                throw new DomainException('ledger.already_reversed', 409);
            }
            $entry = $this->newEntry($staff, $orig->kind, $orig->category_id, -Money::toCents($orig->amount), now('Asia/Colombo')->toDateString(),
                'Reversal of '.$orig->entry_no.': '.trim($reason), $orig->counterparty, $orig->entry_no, $orig->id);
            $this->audit->record('ledger.reversal_recorded', $staff, $entry, ['entry_no' => $entry->entry_no, 'reverses' => $orig->entry_no, 'status' => $entry->status]);

            return $entry;
        });
    }

    /**
     * Income from a confirmed payment (IW-074). The payment flow already applied maker-checker,
     * so the entry is posted directly: maker = checker, decider = second approver (if any).
     */
    public function postFromPayment(StaffUser $checker, ?StaffUser $approver, string $purpose, string $amount, string $date, string $description, string $counterparty, string $reference, string $paymentId): LedgerEntry
    {
        $code = ['subscription' => 'subscriptions', 'advertising' => 'advertising', 'promotion' => 'promotions'][$purpose] ?? 'other_income';
        $categoryId = LedgerCategory::query()->where('code', $code)->value('id') ?? LedgerCategory::query()->where('code', 'other_income')->value('id');
        $number = (int) DB::selectOne("SELECT nextval('ledger_entry_number_seq') AS n")->n;
        $entry = new LedgerEntry;
        $entry->forceFill([
            'entry_no' => sprintf('LE-%s-%06d', now('Asia/Colombo')->format('Y'), $number),
            'kind' => 'income', 'category_id' => $categoryId, 'amount' => $amount, 'occurred_on' => $date,
            'description' => $description, 'counterparty' => $counterparty ?: null, 'reference' => $reference,
            'source_type' => 'payment', 'source_id' => $paymentId, 'status' => 'posted',
            'created_by_staff_id' => $checker->id, 'decided_by_staff_id' => $approver?->id, 'decided_at' => now(),
        ])->save();
        $this->audit->record('ledger.recorded', $checker, $entry, ['entry_no' => $entry->entry_no, 'kind' => 'income', 'amount' => $amount, 'source' => 'payment']);

        return $entry;
    }

    /**
     * Posted totals for a date range (inclusive), by kind and category. Values are decimal strings.
     *
     * @return array{income: string, expense: string, net: string, by_category: list<array{category_id: string, kind: string, total: string}>}
     */
    public function summary(string $from, string $to): array
    {
        $rows = DB::table('ledger_entries')->where('status', 'posted')->whereBetween('occurred_on', [$from, $to])
            ->groupBy('kind', 'category_id')->selectRaw('kind, category_id, SUM(amount)::text AS total')->get();
        $income = 0;
        $expense = 0;
        $by = [];
        foreach ($rows as $r) {
            $c = Money::toCents((string) $r->total);
            $r->kind === 'income' ? $income += $c : $expense += $c;
            $by[] = ['category_id' => (string) $r->category_id, 'kind' => (string) $r->kind, 'total' => Money::fromCents($c)];
        }

        return ['income' => Money::fromCents($income), 'expense' => Money::fromCents($expense), 'net' => Money::fromCents($income - $expense), 'by_category' => $by];
    }

    private function decide(StaffUser $staff, string $entryId, string $to, ?string $note): LedgerEntry
    {
        $this->require($staff, StaffPermission::FinanceApprove);

        return DB::transaction(function () use ($staff, $entryId, $to, $note) {
            $entry = LedgerEntry::query()->lockForUpdate()->find($entryId) ?? throw new DomainException('not_found', 404);
            if ($entry->status !== 'pending_approval') {
                throw new DomainException('ledger.not_pending', 409);
            }
            if ($entry->created_by_staff_id === $staff->id) {
                throw new DomainException('ledger.self_approval', 403);
            }
            $entry->forceFill(['status' => $to, 'decided_by_staff_id' => $staff->id, 'decided_at' => now(), 'decision_note' => $note === null ? null : (trim($note) ?: null)])->save();
            $this->audit->record($to === 'posted' ? 'ledger.approved' : 'ledger.rejected', $staff, $entry, ['entry_no' => $entry->entry_no]);

            return $entry;
        });
    }

    private function newEntry(StaffUser $staff, string $kind, string $categoryId, int $cents, string $date, string $description, ?string $counterparty, ?string $reference, ?string $reversalOf): LedgerEntry
    {
        $threshold = (int) $this->config->effectiveValues()['billing.second_approval_lkr'] * 100;
        $needsApproval = abs($cents) >= $threshold;
        $number = (int) DB::selectOne("SELECT nextval('ledger_entry_number_seq') AS n")->n;
        $entry = new LedgerEntry;
        $entry->forceFill([
            'entry_no' => sprintf('LE-%s-%06d', now('Asia/Colombo')->format('Y'), $number),
            'kind' => $kind,
            'category_id' => $categoryId,
            'amount' => Money::fromCents($cents),
            'occurred_on' => $date,
            'description' => trim($description),
            'counterparty' => $counterparty === null ? null : (trim($counterparty) ?: null),
            'reference' => $reference === null ? null : (trim($reference) ?: null),
            'reversal_of' => $reversalOf,
            'status' => $needsApproval ? 'pending_approval' : 'posted',
            'created_by_staff_id' => $staff->id,
            'decided_at' => $needsApproval ? null : now(),
        ])->save();

        return $entry->fresh();
    }

    private function positiveCents(string $amount): int
    {
        try {
            $cents = Money::toCents($amount);
        } catch (InvalidArgumentException) {
            throw new DomainException('ledger.invalid_amount', 422);
        }
        if ($cents <= 0) {
            throw new DomainException('ledger.invalid_amount', 422);
        }

        return $cents;
    }

    private function require(StaffUser $staff, StaffPermission $p): void
    {
        if (! $staff->hasPermission($p)) {
            throw new DomainException('auth.forbidden', 403);
        }
    }
}
