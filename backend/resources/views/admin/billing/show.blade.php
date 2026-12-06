@extends('layouts.admin')
@section('title', $invoice->number)
@section('main_class', 'wide')
@section('content')
@php($M = \App\Support\Money::class)
<div class="card">
  <h1><code>{{ $invoice->number }}</code> · {{ __('admin.billing.status_'.$invoice->status) }}@if ($invoice->isOverdue()) <span class="pill">{{ __('admin.billing.overdue') }}</span>@endif</h1>
  <dl>
    <dt>{{ __('admin.billing.bill_to') }}</dt><dd>{{ $invoice->bill_to['billing_name'] ?? '' }} · <code>{{ $invoice->actor_id }}</code></dd>
    <dt>{{ __('admin.billing.purpose') }}</dt><dd>{{ __('admin.billing.purpose_'.$invoice->purpose) }}</dd>
    <dt>{{ __('admin.billing.total') }}</dt><dd>LKR {{ $M::format($invoice->total) }} ({{ __('admin.billing.paid') }}: {{ $M::format($invoice->paid_total) }})</dd>
    <dt>{{ __('admin.billing.issued_due') }}</dt><dd>{{ $invoice->issued_on->format('Y-m-d') }} → {{ $invoice->due_on->format('Y-m-d') }}</dd>
    @if ($invoice->creditNote)<dt>{{ __('admin.billing.credit_note') }}</dt><dd><code>{{ $invoice->creditNote->number }}</code> · {{ $invoice->creditNote->reason }}</dd>@endif
  </dl>
  <p><a href="{{ route('admin.billing.print', $invoice->id) }}" target="_blank" rel="noopener">{{ __('admin.billing.print') }}</a></p>
  <table>
    <thead><tr><th>{{ __('admin.billing.line_description') }}</th><th>{{ __('admin.billing.qty') }}</th><th>{{ __('admin.billing.unit_price') }}</th><th>{{ __('admin.billing.discount') }}</th><th>{{ __('admin.billing.tax_rate') }}</th><th>{{ __('admin.finance.amount') }}</th></tr></thead>
    <tbody>@foreach ($invoice->lines as $l)<tr><td>{{ $l->description }}</td><td>{{ $l->quantity }}</td><td>{{ $M::format($l->unit_price) }}</td><td>{{ $M::format($l->discount) }}</td><td>{{ $l->tax_rate }}%</td><td>{{ $M::format($l->line_total) }}</td></tr>@endforeach</tbody>
  </table>
</div>

<h2>{{ __('admin.billing.payments') }}</h2>
@if ($invoice->payments->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.billing.method') }}</th><th>{{ __('admin.finance.amount') }}</th><th>{{ __('admin.billing.paid_on') }}</th><th>{{ __('admin.finance.reference') }}</th><th>{{ __('admin.finance.status') }}</th><th>{{ __('admin.billing.receipt') }}</th></tr></thead>
  <tbody>@foreach ($invoice->payments as $p)<tr><td>{{ __('admin.billing.method_'.$p->method) }}</td><td>{{ $M::format($p->amount) }}</td><td>{{ $p->paid_on->format('Y-m-d') }}</td><td>{{ $p->reference }}</td><td>{{ __('admin.billing.pstatus_'.$p->status) }}</td><td>{{ $p->receipt_number ?? '—' }}</td></tr>@endforeach</tbody>
</table>
@endif

@if ($invoice->status === 'issued')
  @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare))
  <div class="card">
    <h3>{{ __('admin.billing.record_payment') }}</h3>
    <form method="post" action="{{ route('admin.billing.payments.record', $invoice->id) }}" class="row">@csrf
      <div><label for="method">{{ __('admin.billing.method') }}</label><select id="method" name="method">@foreach (['bank_transfer', 'cash_deposit', 'cash'] as $m)<option value="{{ $m }}">{{ __('admin.billing.method_'.$m) }}</option>@endforeach</select></div>
      <div><label for="amount">{{ __('admin.finance.amount_lkr') }}</label><input id="amount" name="amount" inputmode="decimal" required></div>
      <div><label for="paid_on">{{ __('admin.billing.paid_on') }}</label><input id="paid_on" name="paid_on" type="date" value="{{ now('Asia/Colombo')->toDateString() }}" required></div>
      <div><label for="reference">{{ __('admin.finance.reference') }}</label><input id="reference" name="reference" maxlength="80" required></div>
      <div><button type="submit">{{ __('admin.billing.record') }}</button></div>
    </form>
    @foreach (['method', 'amount', 'paid_on', 'reference'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
  </div>
  @endif
  @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove))
  <div class="card">
    <h3>{{ __('admin.billing.cancel') }}</h3>
    <form method="post" action="{{ route('admin.billing.cancel', $invoice->id) }}">@csrf
      <label for="reason">{{ __('admin.billing.cancel_reason') }}</label>
      <textarea id="reason" name="reason" rows="2" minlength="10" maxlength="500" required></textarea>
      @error('reason')<p class="error">{{ $message }}</p>@enderror
      <button type="submit">{{ __('admin.billing.cancel') }}</button>
    </form>
  </div>
  @endif
@endif
@endsection
