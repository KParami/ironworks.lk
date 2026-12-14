@extends('site.layout')
@section('title', $r['title'])
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
@php($cur = $q ? collect($q['versions'])->last() : null)
@php($byItem = $cur ? collect($cur['lines'])->keyBy('item_id') : collect())
<div class="card">
  <p class="muted">{{ $r['number'] }} · {{ __('site.rfq_st_'.$r['status']) }}</p>
  <h1>{{ $r['title'] }}</h1>
  <p>{{ $r['district']['name'] }}@if ($r['town']), {{ $r['town'] }}@endif · {{ __('site.rfq_required_by') }}: {{ $r['required_by'] }} · {{ __('site.rfq_ful_'.$r['fulfilment']) }}
    · {{ $r['alternatives_allowed'] ? __('site.hw_alt_ok') : __('site.hw_alt_no') }}</p>
  <p class="muted">{{ __('site.bz_closes', ['date' => \Illuminate\Support\Carbon::parse($r['closes_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i')]) }}</p>
  @if ($r['notes'])<p class="prewrap">{{ $r['notes'] }}</p>@endif
  @if ($r['site_access'])<p><strong>{{ __('site.rfq_site') }}:</strong> {{ $r['site_access'] }}</p>@endif
</div>

@if ($q)
<div class="card" id="my-boq-quote"><h2>{{ __('site.bz_your_quote') }} <span class="pill">{{ __('site.mq_st_'.$q['status']) }}</span> <span class="muted">{{ __('site.mq_version', ['n' => $q['current_version']]) }}</span></h2>
  @include('site.rfqs._version', ['v' => $cur, 'r' => $r])
  <p class="bz-actions"><a href="{{ route('site.biz.hw.boq.thread', $q['id']) }}">{{ __('site.mq_open') }}</a>
    @if ($q['status'] === 'active')<form method="post" action="{{ route('site.biz.hw.boq.withdraw', $q['id']) }}">@csrf <button class="link" type="submit">{{ __('site.bz_withdraw') }}</button></form>@endif</p>
</div>
@endif

@if ($r['status'] === 'open' && (! $q || in_array($q['status'], ['active', 'withdrawn'], true)))
<div class="card" id="boq-form"><h2>{{ $q ? __('site.bz_revise_quote') : __('site.bz_send_quote') }}</h2>
  <p class="muted">{{ __('site.hw_boq_form_help') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('site.biz.hw.boq.quote', $r['id']) }}">@csrf
    @foreach ($r['items'] as $i => $it)
      @php($a = $byItem[$it['id']] ?? null)
      <fieldset class="bz-svc" id="line-{{ $it['line_no'] }}">
        <legend>{{ $it['line_no'] }}. {{ $it['description'] }} — {{ $it['quantity'] }} {{ __('site.unit_'.$it['unit']) }}</legend>
        <input type="hidden" name="lines[{{ $i }}][item_id]" value="{{ $it['id'] }}">
        <select name="lines[{{ $i }}][available]" aria-label="{{ __('site.hw_can_supply') }}">
          <option value="1" @selected(old("lines.$i.available", ($a['available'] ?? true) ? '1' : '0') === '1')>{{ __('site.hw_can_supply') }}</option>
          <option value="0" @selected(old("lines.$i.available", ($a['available'] ?? true) ? '1' : '0') === '0')>{{ __('site.mq_not_available') }}</option></select>
        <input name="lines[{{ $i }}][quantity]" inputmode="decimal" aria-label="{{ __('site.rfq_qty') }}" placeholder="{{ __('site.rfq_qty') }}" value="{{ old("lines.$i.quantity", $a['quantity'] ?? $it['quantity']) }}">
        <input name="lines[{{ $i }}][unit_price]" inputmode="decimal" aria-label="{{ __('site.mq_unit_price') }}" placeholder="{{ __('site.mq_unit_price') }} (LKR)" value="{{ old("lines.$i.unit_price", $a['unit_price'] ?? '') }}">
        <input name="lines[{{ $i }}][offered_spec]" maxlength="300" aria-label="{{ __('site.hw_offered_spec') }}" placeholder="{{ __('site.hw_offered_spec') }}" value="{{ old("lines.$i.offered_spec", $a['offered_spec'] ?? '') }}">
        @if ($r['alternatives_allowed'])<label><input type="checkbox" name="lines[{{ $i }}][alternative]" value="1" @checked(old("lines.$i.alternative", $a['alternative'] ?? false))> {{ __('site.mq_alternative') }}</label>@endif
        @error("lines.$i.unit_price")<p class="error">{{ $message }}</p>@enderror
      </fieldset>
    @endforeach
    <div class="bz-3">
      <div><label for="fulfilment">{{ __('site.rfq_fulfilment') }}</label><select id="fulfilment" name="fulfilment">
        @foreach (['delivery', 'collection'] as $f)<option value="{{ $f }}" @selected(old('fulfilment', $cur['fulfilment'] ?? ($r['fulfilment'] === 'collection' ? 'collection' : 'delivery')) === $f)>{{ __('site.rfq_ful_'.$f) }}</option>@endforeach</select></div>
      <div><label for="delivery_fee">{{ __('site.mq_delivery') }} (LKR)</label><input id="delivery_fee" name="delivery_fee" inputmode="decimal" value="{{ old('delivery_fee', $cur['delivery_fee'] ?? '') }}"></div>
      <div><label for="loading_fee">{{ __('site.mq_loading') }} (LKR)</label><input id="loading_fee" name="loading_fee" inputmode="decimal" value="{{ old('loading_fee', $cur['loading_fee'] ?? '') }}"></div>
      <div><label for="discount">{{ __('site.mq_discount') }} (LKR)</label><input id="discount" name="discount" inputmode="decimal" value="{{ old('discount', $cur['discount'] ?? '') }}"></div>
      <div><label for="tax">{{ __('site.mq_tax') }} (LKR)</label><input id="tax" name="tax" inputmode="decimal" value="{{ old('tax', $cur['tax'] ?? '') }}"></div>
      <div><label for="tax_note">{{ __('site.hw_tax_note') }}</label><input id="tax_note" name="tax_note" maxlength="120" value="{{ old('tax_note', $cur['tax_note'] ?? '') }}"></div>
      <div><label for="available_from">{{ __('site.mq_available_from') }}</label><input id="available_from" name="available_from" type="date" required value="{{ old('available_from', $cur['available_from'] ?? now('Asia/Colombo')->toDateString()) }}"></div>
      <div><label for="valid_until">{{ __('site.mq_valid_until') }}</label><input id="valid_until" name="valid_until" type="date" required value="{{ old('valid_until', $cur['valid_until'] ?? now('Asia/Colombo')->addDays(14)->toDateString()) }}"></div>
    </div>
    <label for="notes">{{ __('site.rfq_notes') }}</label><textarea id="notes" name="notes" rows="3" maxlength="2000">{{ old('notes', $cur['notes'] ?? '') }}</textarea>
    <p class="muted">{{ __('site.hw_totals_server') }} {{ __('site.bz_no_contact') }}</p>
    <button class="btn" type="submit">{{ $q ? __('site.bz_revise_quote') : __('site.bz_send_quote') }}</button>
  </form>
</div>
@endif
@endsection
