<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Finance\Models\LedgerCategory;
use App\Domain\Finance\Models\LedgerEntry;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Platform income and expenses (ADR-019, BOP-07). finance.prepare records; finance.approve approves. */
class FinanceController extends Controller
{
    use HandlesDomainErrors;

    /** @return array{0: string, 1: string} */
    private function range(Request $request): array
    {
        $today = now('Asia/Colombo');
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && Carbon::hasFormat($v, 'Y-m-d');
        $from = $valid($request->query('from')) ? (string) $request->query('from') : $today->copy()->startOfMonth()->toDateString();
        $to = $valid($request->query('to')) ? (string) $request->query('to') : $today->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    public function index(Request $request, LedgerService $ledger): View
    {
        [$from, $to] = $this->range($request);
        $q = LedgerEntry::query()->with(['category', 'maker'])->whereBetween('occurred_on', [$from, $to]);
        if (in_array($request->query('kind'), ['income', 'expense'], true)) {
            $q->where('kind', $request->query('kind'));
        }
        if (in_array($request->query('status'), ['pending_approval', 'posted', 'rejected'], true)) {
            $q->where('status', $request->query('status'));
        }

        return view('admin.finance.index', [
            'entries' => $q->orderByDesc('occurred_on')->orderByDesc('entry_no')->paginate(50)->withQueryString(),
            'summary' => $ledger->summary($from, $to),
            'categories' => LedgerCategory::query()->orderBy('kind')->orderBy('code')->get()->keyBy('id'),
            'pending' => LedgerEntry::query()->where('status', 'pending_approval')->count(),
            'from' => $from, 'to' => $to,
            'me' => $this->me(),
        ]);
    }

    public function create(): View
    {
        return view('admin.finance.create', ['categories' => LedgerCategory::query()->where('active', true)->orderBy('kind')->orderBy('code')->get()]);
    }

    public function store(Request $request, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['income', 'expense'])],
            'category_id' => ['required', 'uuid'],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'min:3', 'max:500'],
            'counterparty' => ['nullable', 'string', 'max:160'],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);
        try {
            $entry = $ledger->record($this->me(), $data);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('admin.finance.show', $entry->id)->with('status', __('admin.finance.recorded_'.$entry->status));
    }

    public function show(string $entryId): View
    {
        $entry = LedgerEntry::query()->with(['category', 'maker', 'decider', 'original', 'reversal'])->find($entryId) ?? abort(404);

        return view('admin.finance.show', ['entry' => $entry, 'me' => $this->me()]);
    }

    public function decide(Request $request, string $entryId, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => [Rule::requiredIf(fn () => $request->input('decision') === 'reject'), 'nullable', 'string', 'min:5', 'max:500'],
        ]);

        return $this->attempt(fn () => $data['decision'] === 'approve'
            ? $ledger->approve($this->me(), $entryId, $data['note'] ?? null)
            : $ledger->reject($this->me(), $entryId, (string) $data['note']), __('admin.finance.decided_'.$data['decision']));
    }

    public function reverse(Request $request, string $entryId, LedgerService $ledger): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']])['reason'];
        try {
            $rev = $ledger->reverse($this->me(), $entryId, $reason);
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('admin.finance.show', $rev->id)->with('status', __('admin.finance.reversal_'.$rev->status));
    }

    /** CSV of posted entries for the range. Cells that start like a formula are neutralised (CSV injection). */
    public function export(Request $request, AuditLog $audit): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $audit->record('ledger.exported', $this->me(), null, ['from' => $from, 'to' => $to]);
        $rows = LedgerEntry::query()->with('category')->where('status', 'posted')->whereBetween('occurred_on', [$from, $to])->orderBy('occurred_on')->orderBy('entry_no')->cursor();
        $safe = fn (?string $v) => $v !== null && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Sinhala/Tamil correctly
            fputcsv($out, ['entry_no', 'date', 'kind', 'category', 'amount_lkr', 'description', 'counterparty', 'reference', 'reverses']);
            foreach ($rows as $e) {
                fputcsv($out, [$e->entry_no, $e->occurred_on->toDateString(), $e->kind, $safe($e->category?->label()), $e->amount,
                    $safe($e->description), $safe($e->counterparty), $safe($e->reference), $e->reversal_of ? 'yes' : '']);
            }
            fclose($out);
        }, "ironworks-ledger-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    public function categories(): View
    {
        return view('admin.finance.categories', ['categories' => LedgerCategory::query()->orderBy('kind')->orderBy('code')->get(), 'me' => $this->me()]);
    }

    public function storeCategory(Request $request, AuditLog $audit): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,39}$/', 'unique:ledger_categories,code'],
            'kind' => ['required', Rule::in(['income', 'expense'])],
            'name.en' => ['required', 'string', 'max:80'], 'name.si' => ['required', 'string', 'max:80'], 'name.ta' => ['required', 'string', 'max:80'],
        ]);
        $cat = LedgerCategory::query()->create(['code' => $data['code'], 'kind' => $data['kind'], 'name' => $data['name'], 'active' => true]);
        $audit->record('ledger.category_created', $this->me(), $cat, ['code' => $cat->code]);

        return back()->with('status', __('admin.finance.category_saved'));
    }

    public function toggleCategory(string $categoryId, AuditLog $audit): RedirectResponse
    {
        $cat = LedgerCategory::query()->find($categoryId) ?? abort(404);
        $cat->forceFill(['active' => ! $cat->active])->save();
        $audit->record('ledger.category_'.($cat->active ? 'enabled' : 'disabled'), $this->me(), $cat, ['code' => $cat->code]);

        return back()->with('status', __('admin.finance.category_saved'));
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
