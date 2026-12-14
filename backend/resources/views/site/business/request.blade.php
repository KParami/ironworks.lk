@extends('site.layout')
@section('title', $r['title'])
@section('noindex', '1')
@section('content')
@include('site.business._nav')
<div class="card">
  <p class="muted">{{ $r['number'] }} · {{ $r['category_title'] }}</p>
  <h1>{{ $r['title'] }}</h1>
  <p class="prewrap">{{ $r['description'] }}</p>
  <p>{{ $r['district']['name'] }}@if ($r['area']), {{ $r['area'] }}@endif · {{ __('site.timing_'.$r['timing']) }} · {{ __('site.includes_'.$r['scope']) }}
    @if ($r['budget_min'] || $r['budget_max'])· {{ __('site.bz_budget') }}: @if ($r['budget_min'])LKR {{ \App\Support\Money::format($r['budget_min']) }}@endif @if ($r['budget_max'])– LKR {{ \App\Support\Money::format($r['budget_max']) }}@endif @endif</p>
  <p class="muted">{{ __('site.bz_closes', ['date' => \Illuminate\Support\Carbon::parse($r['closes_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i')]) }} · {{ __('site.rstatus_'.$r['status']) }}</p>
  <p class="muted">{{ __('site.bz_customer_private') }}</p>
</div>

@if ($q)
  <div class="card" id="my-quote">
    <h2>{{ __('site.bz_your_quote') }} <span class="pill">{{ __('site.bz_qstatus_'.$q['status']) }}</span></h2>
    <p><strong>LKR {{ \App\Support\Money::format($q['amount']) }}</strong> · @if ($q['price_basis'] === 'per_unit'){{ __('site.qbasis_per_unit', ['unit' => $q['unit']]) }}@else{{ __('site.qbasis_'.$q['price_basis']) }}@endif · {{ __('site.includes_'.$q['includes']) }}</p>
    <p class="prewrap">{{ $q['message'] }}</p>
    <p class="muted">{{ __('site.valid_until', ['date' => $q['valid_until']]) }}@if ($q['version'] > 1) · {{ __('site.revised', ['n' => $q['version']]) }}@endif</p>
    <p><a href="{{ route('site.biz.quotes.thread', $q['id']) }}">{{ __('site.messages') }}@if ($q['unread'] > 0) ({{ __('site.unread', ['n' => $q['unread']]) }})@endif</a></p>
    @if ($q['status'] === 'active')
      <form method="post" action="{{ route('site.biz.quotes.withdraw', $q['id']) }}">@csrf <button class="link" type="submit">{{ __('site.bz_withdraw') }}</button></form>
    @endif
  </div>
@endif

@if ($r['status'] === 'open' && (! $q || in_array($q['status'], ['active', 'withdrawn'], true)))
  <div class="card" id="quote-form">
    <h2>{{ $q ? __('site.bz_revise_quote') : __('site.bz_send_quote') }}</h2>
    @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
    <form method="post" action="{{ route('site.biz.quote', $r['id']) }}">@csrf
      <label for="amount">{{ __('site.bz_amount') }}</label>
      <input id="amount" name="amount" inputmode="decimal" required value="{{ old('amount', $q['amount'] ?? '') }}">
      @error('amount')<p class="error">{{ $message }}</p>@enderror
      <label for="price_basis">{{ __('site.bz_basis') }}</label>
      <select id="price_basis" name="price_basis" required>
        @foreach ($bases as $b)<option value="{{ $b }}" @selected(old('price_basis', $q['price_basis'] ?? 'fixed') === $b)>{{ __('site.bz_qbasis_'.$b) }}</option>@endforeach
      </select>
      <label for="unit">{{ __('site.bz_unit') }}</label>
      <input id="unit" name="unit" maxlength="30" value="{{ old('unit', $q['unit'] ?? '') }}">
      @error('unit')<p class="error">{{ $message }}</p>@enderror
      <label for="includes">{{ __('site.bz_includes') }}</label>
      <select id="includes" name="includes">
        @foreach (['both', 'labour', 'material'] as $i)<option value="{{ $i }}" @selected(old('includes', $q['includes'] ?? 'both') === $i)>{{ __('site.includes_'.$i) }}</option>@endforeach
      </select>
      <label for="message">{{ __('site.bz_message') }}</label>
      <textarea id="message" name="message" rows="5" maxlength="2000" required>{{ old('message', $q['message'] ?? '') }}</textarea>
      @error('message')<p class="error">{{ $message }}</p>@enderror
      <p class="muted">{{ __('site.bz_no_contact') }}</p>
      <div class="bz-3">
        <div><label for="start_in_days">{{ __('site.bz_start_in') }}</label><input id="start_in_days" name="start_in_days" type="number" min="0" max="365" value="{{ old('start_in_days', $q['start_in_days'] ?? '') }}"></div>
        <div><label for="duration_days">{{ __('site.bz_duration') }}</label><input id="duration_days" name="duration_days" type="number" min="1" max="730" value="{{ old('duration_days', $q['duration_days'] ?? '') }}"></div>
        <div><label for="valid_days">{{ __('site.bz_valid_days') }}</label><input id="valid_days" name="valid_days" type="number" min="1" max="60" value="{{ old('valid_days', 14) }}"></div>
      </div>
      <button class="btn" type="submit">{{ $q ? __('site.bz_revise_quote') : __('site.bz_send_quote') }}</button>
    </form>
  </div>
@endif
@endsection
