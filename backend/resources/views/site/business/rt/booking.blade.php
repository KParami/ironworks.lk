@extends('site.layout')
@section('title', $b['number'])
@section('noindex', '1')
@section('content')
@include('site.business.rt._nav')
@php($lkr = fn ($v) => $v === null ? '—' : 'LKR '.\App\Support\Money::format($v))
@php($t = fn ($v) => \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Colombo')->format('Y-m-d H:i'))
<div class="card">
  <p class="muted">{{ $b['number'] }} · {{ __('site.bz_customer') }}</p>
  <h1>{{ $b['item']['title'] }} <span class="pill">{{ __('site.rt_bstatus_'.$b['status']) }}</span></h1>
  <p>{{ __('site.dates') }}: {{ $b['start_date'] }} → {{ $b['end_date'] }} · × {{ $b['quantity'] }}@if ($b['units'] ?? []) · {{ implode(', ', $b['units']) }}@endif</p>
  <p>{{ __('site.rental_price') }}: <strong>{{ $lkr($b['rental_amount']) }}</strong> · {{ __('site.deposit') }}: {{ $lkr($b['deposit_amount']) }}
    @if ($b['deposit_received']) · {{ __('site.deposit_received') }}: {{ $lkr($b['deposit_received']) }}@endif @if ($b['deposit_returned']) · {{ __('site.deposit_returned') }}: {{ $lkr($b['deposit_returned']) }}@endif</p>
  <p>{{ $b['site_district']['name'] ?? '' }}@if ($b['site_area']), {{ $b['site_area'] }}@endif · {{ $b['delivery'] ? __('site.rt_delivery_asked') : __('site.rt_collect') }}@if ($b['with_operator']) · {{ __('site.rt_with_operator') }}@endif</p>
  <p class="prewrap">{{ $b['purpose'] }}</p>
  @if ($b['site_access'])<p><strong>{{ __('site.rfq_site') }}:</strong> {{ $b['site_access'] }}</p>@endif
  @if ($b['proposed_start'])<p>{{ __('site.rt_you_proposed', ['start' => $b['proposed_start'], 'end' => $b['proposed_end']]) }}</p>@endif
  @if ($b['status'] === 'requested' && $b['expires_at'])<p class="muted">{{ __('site.hw_confirm_by', ['time' => $t($b['expires_at'])]) }}</p>@endif
  <p class="muted">{{ __('site.rt_pay_directly') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror

  @if ($b['status'] === 'requested')
    <div class="bz-actions" id="request-actions">
      <form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], 'accept']) }}">@csrf <button class="btn" type="submit">{{ __('site.rt_accept') }}</button></form>
      <form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], 'decline']) }}">@csrf <input name="reason" maxlength="300" placeholder="{{ __('site.hw_decline_reason') }}" aria-label="{{ __('site.hw_decline_reason') }}"><button class="btn secondary" type="submit">{{ __('site.hw_decline') }}</button></form>
    </div>
    <form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], 'propose']) }}" class="bz-3" id="propose">@csrf
      <div><label for="ps">{{ __('site.rt_other_start') }}</label><input id="ps" type="date" name="start_date" required></div>
      <div><label for="pe">{{ __('site.rt_other_end') }}</label><input id="pe" type="date" name="end_date" required></div>
      <div><button class="btn secondary" type="submit">{{ __('site.rt_propose') }}</button></div>
    </form>
  @endif
  @if ($b['extension_end'])
    <div class="notice" id="extension">{{ __('site.rt_extension_asked', ['date' => $b['extension_end']]) }}
      <div class="bz-actions"><form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], 'extension-approve']) }}">@csrf <button class="btn" type="submit">{{ __('site.rt_approve') }}</button></form>
        <form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], 'extension-decline']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.hw_decline') }}</button></form></div></div>
  @endif
</div>

@if (in_array($b['status'], ['confirmed', 'active'], true))
<div class="card" id="record-form"><h2>{{ $b['status'] === 'confirmed' ? __('site.rt_record_handover') : __('site.rt_record_return') }}</h2>
  <p class="muted">{{ __('site.rt_record_help') }}</p>
  <form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], $b['status'] === 'confirmed' ? 'handover' : 'return']) }}">@csrf
    <label for="condition_note">{{ __('site.rt_condition') }}</label><textarea id="condition_note" name="condition_note" rows="2" required minlength="3" maxlength="1000"></textarea>
    @error('condition_note')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-3">
      <div><label for="accessories">{{ __('site.accessories') }}</label><input id="accessories" name="accessories" maxlength="500"></div>
      <div><label for="meter_reading">{{ __('site.meter') }}</label><input id="meter_reading" name="meter_reading" maxlength="30"></div>
      <div><label for="fuel_level">{{ __('site.fuel') }}</label><input id="fuel_level" name="fuel_level" maxlength="30"></div>
      @if ($b['status'] === 'confirmed')<div><label for="deposit_received">{{ __('site.rt_deposit_received') }}</label><input id="deposit_received" name="deposit_received" inputmode="decimal"></div>@endif
    </div>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>
@endif

@if (($b['records'] ?? []) !== [])
<div class="card"><h2>{{ __('site.rt_records') }}</h2>
  @foreach ($b['records'] as $r)
    <p><strong>{{ $r['kind'] === 'handover' ? __('site.handover') : __('site.returned') }}</strong> · {{ $t($r['recorded_at']) }} · {{ implode(', ', $r['units'] ?? []) }}<br>
      {{ $r['condition_note'] }}@if ($r['accessories']) · {{ __('site.accessories') }}: {{ $r['accessories'] }}@endif @if ($r['meter_reading']) · {{ __('site.meter') }}: {{ $r['meter_reading'] }}@endif @if ($r['fuel_level']) · {{ __('site.fuel') }}: {{ $r['fuel_level'] }}@endif
      <br><span class="muted">@if ($r['customer_ack_at']){{ __('site.rt_customer_ack') }} {{ $t($r['customer_ack_at']) }}@if ($r['customer_note']) — {{ $r['customer_note'] }}@endif @else{{ __('site.rt_customer_not_ack') }}@endif</span></p>
  @endforeach
</div>
@endif

@if (in_array($b['status'], ['active', 'returned'], true) || ($b['charges'] ?? []) !== [])
<div class="card" id="charges"><h2>{{ __('site.extra_charges') }}</h2>
  @foreach ($b['charges'] ?? [] as $c)
    <p>{{ __('site.charge_'.$c['kind']) }} · {{ $c['description'] }} · {{ $lkr($c['amount']) }} · <span class="pill">{{ __('site.rt_cstatus_'.$c['status']) }}</span>
      @if ($c['customer_note'])<br><span class="muted">{{ $c['customer_note'] }}</span>@endif
      @if ($c['status'] === 'proposed')<form method="post" action="{{ route('site.biz.rt.charge.withdraw', $c['id']) }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.rt_withdraw_charge') }}</button></form>@endif</p>
  @endforeach
  @if (in_array($b['status'], ['active', 'returned'], true))
  <form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], 'charges']) }}" class="bz-3">@csrf
    <div><label for="ckind">{{ __('site.hw_reason') }}</label><select id="ckind" name="kind">@foreach (['late', 'damage', 'fuel', 'cleaning', 'delivery', 'other'] as $k)<option value="{{ $k }}">{{ __('site.charge_'.$k) }}</option>@endforeach</select></div>
    <div><label for="cdesc">{{ __('site.hw_description') }}</label><input id="cdesc" name="description" required minlength="3" maxlength="300"></div>
    <div><label for="camount">LKR</label><input id="camount" name="amount" inputmode="decimal" required></div>
    <div><button class="btn secondary" type="submit">{{ __('site.rt_add_charge') }}</button></div>
  </form>
  @endif
</div>
@endif

@if ($b['status'] === 'returned')
<div class="card" id="complete"><h2>{{ __('site.rt_complete') }}</h2>
  <form method="post" action="{{ route('site.biz.rt.booking.act', [$b['id'], 'complete']) }}" class="bz-3">@csrf
    <div><label for="deposit_returned">{{ __('site.rt_deposit_returned') }}</label><input id="deposit_returned" name="deposit_returned" inputmode="decimal"></div>
    <div><button class="btn" type="submit">{{ __('site.rt_complete') }}</button></div>
  </form>
</div>
@endif

<div class="card" id="booking-messages"><h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.bz_messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : __('site.bz_customer') }}</strong> · {{ $t($m['created_at']) }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  <form method="post" action="{{ route('site.biz.rt.booking.message', $b['id']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'rental_booking', 'id' => $b['id'], 'biz' => true])
@endsection
