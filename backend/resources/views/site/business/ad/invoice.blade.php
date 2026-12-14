@extends('site.layout')
@section('title', $i['number'])
@section('noindex', '1')
@section('content')
@include('site.business.ad._nav')
@php($lkr = fn ($v) => 'LKR '.\App\Support\Money::format($v))
<div class="card">
  <p class="muted">{{ $i['issued_on'] }} · {{ __('site.adw_due', ['date' => $i['due_on']]) }}</p>
  <h1>{{ $i['number'] }} <span class="pill {{ $i['status'] === 'paid' ? 'ok' : '' }}">{{ $i['overdue'] ? __('site.adw_overdue') : __('site.adw_inv_'.$i['status']) }}</span></h1>
  <table class="bz-table"><thead><tr><th>{{ __('site.hw_description') }}</th><th>{{ __('site.rfq_qty') }}</th><th>{{ __('site.mq_unit_price') }}</th><th>{{ __('site.mq_line_total') }}</th></tr></thead><tbody>
    @foreach ($i['lines'] as $l)<tr><td>{{ $l['description'] }}</td><td>{{ $l['quantity'] }}</td><td>{{ $lkr($l['unit_price']) }}</td><td>{{ $lkr($l['line_total']) }}</td></tr>@endforeach
  </tbody></table>
  <p>{{ __('site.adw_subtotal') }}: {{ $lkr($i['subtotal']) }} · {{ __('site.mq_discount') }}: {{ $lkr($i['discount_total']) }} · {{ __('site.mq_tax') }}: {{ $lkr($i['tax_total']) }}
    · <strong>{{ __('site.total') }}: {{ $lkr($i['total']) }}</strong> · {{ __('site.adw_paid') }}: {{ $lkr($i['paid_total']) }}</p>
  @if ($i['credit_note'])<p class="notice">{{ __('site.adw_credit_note', ['number' => $i['credit_note']['number']]) }}</p>@endif
  <p><a href="{{ route('site.biz.invoice.print', $i['id']) }}" id="print-link">{{ __('site.adw_print') }}</a></p>
</div>

@if ($i['payments'] !== [])
<div class="card"><h2>{{ __('site.adw_payments') }}</h2><ul>
  @foreach ($i['payments'] as $p)<li>{{ $p['paid_on'] ?? '' }} · {{ __('site.adw_m_'.$p['method']) }} · {{ $lkr($p['amount']) }} · {{ $p['reference'] ?? '' }} · <span class="pill">{{ __('site.adw_p_'.$p['status']) }}</span></li>@endforeach
</ul></div>
@endif

@if ($i['status'] === 'issued')
<div class="card" id="pay"><h2>{{ __('site.adw_how_to_pay') }}</h2>
  @if ($methods === [])
    <p id="no-methods">{{ __('site.adw_no_methods') }}</p>
  @else
    @foreach ($methods as $m)
      <div class="bz-issue" id="method-{{ $m['code'] }}"><h3>{{ __('site.adw_m_'.$m['code']) }}</h3>
        @if (($m['extra']['account_number'] ?? '') !== '')<p>{{ $m['extra']['account_name'] }} · {{ $m['extra']['bank'] }}@if ($m['extra']['branch']), {{ $m['extra']['branch'] }}@endif · <strong>{{ $m['extra']['account_number'] }}</strong></p>@endif
        @if ($m['code'] === 'lankaqr')<p>{{ $m['extra']['merchant_name'] }}</p><img src="{{ route('site.biz.billing.qr') }}" alt="LankaQR" width="220" height="220">@endif
        @php($ins = is_array($m['instructions']) ? ($m['instructions'][app()->getLocale()] ?? ($m['instructions']['en'] ?? '')) : (string) $m['instructions'])
        @if ($ins !== '')<p class="prewrap">{{ $ins }}</p>@endif
      </div>
    @endforeach
    <p class="muted">{{ __('site.adw_reference_help', ['number' => $i['number']]) }}</p>
    <h3>{{ __('site.adw_record_payment') }}</h3>
    <form method="post" action="{{ route('site.biz.invoice.pay', $i['id']) }}" class="bz-3">@csrf
      <div><label for="method">{{ __('site.adw_method') }}</label><select id="method" name="method">@foreach ($methods as $m)<option value="{{ $m['code'] }}">{{ __('site.adw_m_'.$m['code']) }}</option>@endforeach</select></div>
      <div><label for="amount">LKR</label><input id="amount" name="amount" inputmode="decimal" required value="{{ old('amount', \App\Support\Money::fromCents(\App\Support\Money::toCents((string) $i['total']) - \App\Support\Money::toCents((string) $i['paid_total']))) }}"></div>
      <div><label for="paid_on">{{ __('site.adw_paid_on') }}</label><input id="paid_on" type="date" name="paid_on" required value="{{ old('paid_on', now('Asia/Colombo')->toDateString()) }}"></div>
      <div><label for="reference">{{ __('site.adw_reference') }}</label><input id="reference" name="reference" required minlength="3" maxlength="80" value="{{ old('reference') }}"></div>
      <div><button class="btn" type="submit">{{ __('site.adw_send_payment') }}</button></div>
    </form>
    @error('reference')<p class="error">{{ $message }}</p>@enderror
    @error('amount')<p class="error">{{ $message }}</p>@enderror
    <p class="muted">{{ __('site.adw_slip_in_app') }}</p>
  @endif
</div>
@endif
@endsection
