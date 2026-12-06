{{-- Invoice / receipt (BOP-08). Used for email and the printable copy. Everything escaped; no scripts. --}}
@php($M = \App\Support\Money::class)
@php($s = $invoice->seller)
@php($loc = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $loc }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $kind === 'receipt' ? __('billing.receipt') : __('billing.invoice') }} {{ $kind === 'receipt' ? $payment?->receipt_number : $invoice->number }}</title>
<style>
  body { font-family: "Noto Sans", "Noto Sans Sinhala", "Noto Sans Tamil", Arial, sans-serif; color:#222; margin:24px; font-size:14px; }
  h1 { font-size:22px; margin:0 0 4px; } table { border-collapse:collapse; width:100%; margin-top:16px; }
  th, td { border-bottom:1px solid #ddd; padding:6px; text-align:left; } td.num, th.num { text-align:right; }
  .muted { color:#666; } .box { display:flex; gap:32px; flex-wrap:wrap; margin-top:12px; } .totals td { border:0; }
  .stamp { display:inline-block; border:2px solid #2e7d32; color:#2e7d32; padding:2px 8px; font-weight:bold; }
  .void { border-color:#b00020; color:#b00020; }
  @media print { body { margin:0; } }
</style>
</head>
<body>
  <h1>{{ $kind === 'receipt' ? __('billing.receipt') : __('billing.invoice') }}
    <span class="muted">{{ $kind === 'receipt' ? $payment?->receipt_number : $invoice->number }}</span></h1>
  @if ($invoice->status === 'paid' && $kind !== 'receipt')<span class="stamp">{{ __('billing.paid') }}</span>@endif
  @if ($invoice->status === 'cancelled')<span class="stamp void">{{ __('billing.cancelled') }}</span>@endif
  <div class="box">
    <div>
      <strong>{{ $s['legal_name'] ?: $s['trading_name'] }}</strong><br>
      @if ($s['legal_name'] && $s['trading_name'] !== $s['legal_name']){{ $s['trading_name'] }}<br>@endif
      {{ is_array($s['address'] ?? null) ? ($s['address'][$loc] ?: ($s['address']['en'] ?? '')) : '' }}<br>
      @if ($s['registration_no']){{ __('billing.registration_no') }}: {{ $s['registration_no'] }}<br>@endif
      @if ($s['tax_id']){{ __('billing.tax_id') }}: {{ $s['tax_id'] }}<br>@endif
      {{ $s['phone'] }} {{ $s['email'] }}
    </div>
    <div>
      <span class="muted">{{ __('billing.bill_to') }}</span><br>
      <strong>{{ $invoice->bill_to['billing_name'] ?? '' }}</strong><br>
      @if (! empty($invoice->bill_to['address']))<span style="white-space:pre-wrap">{{ $invoice->bill_to['address'] }}</span><br>@endif
      @if (! empty($invoice->bill_to['tax_id'])){{ __('billing.tax_id') }}: {{ $invoice->bill_to['tax_id'] }}@endif
    </div>
    <div>
      {{ __('billing.invoice_no') }}: {{ $invoice->number }}<br>
      {{ __('billing.issued_on') }}: {{ $invoice->issued_on->format('Y-m-d') }}<br>
      {{ __('billing.due_on') }}: {{ $invoice->due_on->format('Y-m-d') }}
      @if ($kind === 'receipt' && $payment)<br>{{ __('billing.paid_on') }}: {{ $payment->paid_on->format('Y-m-d') }}<br>{{ __('billing.reference') }}: {{ $payment->reference }}@endif
    </div>
  </div>
  @if ($kind === 'receipt' && $payment)
    <p><strong>{{ __('billing.received', ['amount' => 'LKR '.$M::format($payment->amount)]) }}</strong></p>
  @endif
  <table>
    <thead><tr><th>{{ __('billing.description') }}</th><th class="num">{{ __('billing.qty') }}</th><th class="num">{{ __('billing.unit_price') }}</th><th class="num">{{ __('billing.discount') }}</th>@if ($invoice->tax_total !== '0.00')<th class="num">{{ __('billing.tax') }}</th>@endif<th class="num">{{ __('billing.amount') }}</th></tr></thead>
    <tbody>
    @foreach ($invoice->lines as $l)
      <tr><td>{{ $l->description }}</td><td class="num">{{ $l->quantity }}</td><td class="num">{{ $M::format($l->unit_price) }}</td><td class="num">{{ $M::format($l->discount) }}</td>@if ($invoice->tax_total !== '0.00')<td class="num">{{ $l->tax_rate }}% · {{ $M::format($l->tax_amount) }}</td>@endif<td class="num">{{ $M::format($l->line_total) }}</td></tr>
    @endforeach
    </tbody>
  </table>
  <table class="totals">
    <tr><td class="num">{{ __('billing.subtotal') }}</td><td class="num">LKR {{ $M::format($invoice->subtotal) }}</td></tr>
    @if ($invoice->discount_total !== '0.00')<tr><td class="num">{{ __('billing.discount') }}</td><td class="num">− LKR {{ $M::format($invoice->discount_total) }}</td></tr>@endif
    @if ($invoice->tax_total !== '0.00')<tr><td class="num">{{ __('billing.tax') }}</td><td class="num">LKR {{ $M::format($invoice->tax_total) }}</td></tr>@endif
    <tr><td class="num"><strong>{{ __('billing.total') }}</strong></td><td class="num"><strong>LKR {{ $M::format($invoice->total) }}</strong></td></tr>
    <tr><td class="num">{{ __('billing.paid_so_far') }}</td><td class="num">LKR {{ $M::format($invoice->paid_total) }}</td></tr>
  </table>
  @if ($invoice->notes)<p style="white-space:pre-wrap">{{ $invoice->notes }}</p>@endif
  @if ($instructions && $invoice->status === 'issued' && $instructions['account_number'] !== '')
    <h3>{{ __('billing.how_to_pay') }}</h3>
    <p>{{ $instructions['account_name'] }} · {{ $instructions['bank'] }} {{ $instructions['branch'] }} · {{ $instructions['account_number'] }}</p>
    @if (($instructions['instructions'][$loc] ?? '') !== '')<p style="white-space:pre-wrap">{{ $instructions['instructions'][$loc] }}</p>@endif
  @endif
  <p class="muted">{{ __('billing.footer') }}</p>
</body>
</html>
