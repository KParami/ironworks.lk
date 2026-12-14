@extends('site.layout')
@section('title', $l['title'] ?? __('site.prw_add'))
@section('noindex', '1')
@section('content')
@include('site.business.pr._nav')
<h1>{{ $l['title'] ?? __('site.prw_add') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($l)
<div class="card" id="status-card">
  <p>{{ $l['number'] }} · <span class="pill">{{ __('site.prw_st_'.$l['status']) }}</span>@if ($l['expires_at']) · {{ __('site.prw_expires', ['date' => \Illuminate\Support\Carbon::parse($l['expires_at'])->timezone('Asia/Colombo')->format('Y-m-d')]) }}@endif</p>
  @if ($l['staff_note'])<p class="notice">{{ __('site.prw_staff_note') }}: {{ $l['staff_note'] }}</p>@endif
  <div class="bz-actions">
    @if (in_array($l['status'], ['draft', 'changes_requested', 'withdrawn', 'expired', 'rejected'], true))
      <form method="post" action="{{ route('site.biz.pr.listing.act', [$l['id'], 'submit']) }}">@csrf <button class="btn" type="submit">{{ __('site.prw_submit') }}</button></form>
    @endif
    @if ($l['status'] === 'published')
      <form method="post" action="{{ route('site.biz.pr.listing.act', [$l['id'], 'reconfirm']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.prw_reconfirm') }}</button></form>
    @endif
    @if (in_array($l['status'], ['submitted', 'published', 'paused', 'changes_requested'], true))
      <form method="post" action="{{ route('site.biz.pr.listing.act', [$l['id'], 'withdraw']) }}">@csrf <button class="link" type="submit">{{ __('site.prw_withdraw') }}</button></form>
    @endif
    <form method="post" action="{{ route('site.biz.pr.listing.occupancy', $l['id']) }}">@csrf
      <select name="occupancy" aria-label="{{ __('site.prw_occupancy') }}">@foreach (['available', 'under_negotiation', 'held', 'leased', 'unavailable'] as $o)<option value="{{ $o }}" @selected($l['occupancy'] === $o)>{{ __('site.prw_occ_'.$o) }}</option>@endforeach</select>
      <button class="btn secondary" type="submit">{{ __('site.prw_set_occupancy') }}</button></form>
  </div>
</div>
@endif

<div class="card">
  @php($v = fn (string $k, $d = null) => old($k, $l[$k] ?? $d))
  @php($pr = fn (string $k) => old($k, $l['price'][$k] ?? null))
  @php($chk = fn (string $k, bool $d = false) => (bool) old($k, $l[$k] ?? $d))
  <form method="post" action="{{ $l ? route('site.biz.pr.listing.update', $l['id']) : route('site.biz.pr.listing.store') }}">@csrf
    <label for="category">{{ __('site.pr_type') }}</label>
    <select id="category" name="category" required><option value="">—</option>
      @foreach ($families as $f)<optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(old('category', $l['category']['code'] ?? '') === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>@endforeach
    </select>
    @error('category')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-checks">
      <input type="hidden" name="for_rent" value="0"><label><input type="checkbox" name="for_rent" value="1" @checked($chk('for_rent', true))> {{ __('site.pr_rent') }}</label>
      <input type="hidden" name="for_lease" value="0"><label><input type="checkbox" name="for_lease" value="1" @checked($chk('for_lease'))> {{ __('site.pr_lease') }}</label>
    </div>
    <label for="title">{{ __('site.prw_title') }}</label><input id="title" name="title" required minlength="5" maxlength="120" value="{{ $v('title') }}">
    @error('title')<p class="error">{{ $message }}</p>@enderror
    <label for="description">{{ __('site.hw_description') }}</label><textarea id="description" name="description" rows="5" required minlength="20" maxlength="5000">{{ $v('description') }}</textarea>
    @error('description')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-3">
      <div><label for="district">{{ __('site.district') }}</label><select id="district" name="district" required><option value="">—</option>
        @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district', $l['district']['code'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
      <div><label for="town">{{ __('site.prw_town') }}</label><input id="town" name="town" required minlength="2" maxlength="60" value="{{ $v('town') }}"></div>
      <div><label for="lister">{{ __('site.prw_lister') }}</label><select id="lister" name="lister"><option value="owner" @selected($v('lister', 'owner') === 'owner')>{{ __('site.pr_owner') }}</option><option value="agent" @selected($v('lister') === 'agent')>{{ __('site.pr_agent') }}</option></select></div>
    </div>
    <label for="exact_address">{{ __('site.prw_exact_address') }}</label><input id="exact_address" name="exact_address" maxlength="300" value="{{ $v('exact_address') }}">
    <div class="bz-3">
      <div><label for="lat">{{ __('site.prw_lat') }}</label><input id="lat" name="lat" inputmode="decimal" value="{{ old('lat', $l['exact_point']['lat'] ?? '') }}"></div>
      <div><label for="lng">{{ __('site.prw_lng') }}</label><input id="lng" name="lng" inputmode="decimal" value="{{ old('lng', $l['exact_point']['lng'] ?? '') }}"></div>
    </div>
    @error('lat')<p class="error">{{ $message }}</p>@enderror
    <p class="muted">{{ __('site.prw_address_private') }}</p>
    <input type="hidden" name="source_locale" value="{{ $l['source_locale'] ?? app()->getLocale() }}">
    <div class="bz-3">
      <div><label for="floor_area">{{ __('site.pr_floor_area') }}</label><input id="floor_area" name="floor_area" inputmode="decimal" required value="{{ $v('floor_area') }}"></div>
      <div><label for="area_unit">{{ __('site.prw_unit') }}</label><select id="area_unit" name="area_unit"><option value="sqft" @selected($v('area_unit', 'sqft') === 'sqft')>sq ft</option><option value="sqm" @selected($v('area_unit') === 'sqm')>m²</option></select></div>
      <div><label for="land_area">{{ __('site.prw_land_area') }}</label><input id="land_area" name="land_area" inputmode="decimal" value="{{ $v('land_area') }}"></div>
      <div><label for="land_unit">{{ __('site.prw_unit') }}</label><select id="land_unit" name="land_unit">@foreach (['perches', 'acres', 'sqm'] as $u)<option value="{{ $u }}" @selected($v('land_unit', 'perches') === $u)>{{ __('site.prw_lu_'.$u) }}</option>@endforeach</select></div>
      <div><label for="clear_height_m">{{ __('site.pr_clear_height') }}</label><input id="clear_height_m" name="clear_height_m" inputmode="decimal" value="{{ $v('clear_height_m') }}"></div>
      <div><label for="road_width_ft">{{ __('site.pr_road') }}</label><input id="road_width_ft" name="road_width_ft" inputmode="decimal" value="{{ $v('road_width_ft') }}"></div>
      <div><label for="loading_docks">{{ __('site.pr_docks') }}</label><input id="loading_docks" name="loading_docks" type="number" min="0" max="200" value="{{ $v('loading_docks') }}"></div>
      <div><label for="power_kva">{{ __('site.prw_power') }}</label><input id="power_kva" name="power_kva" type="number" min="1" max="60000" value="{{ $v('power_kva') }}"></div>
      <div><label for="parking">{{ __('site.prw_parking') }}</label><input id="parking" name="parking" type="number" min="0" max="5000" value="{{ $v('parking') }}"></div>
      <div><label for="toilets">{{ __('site.prw_toilets') }}</label><input id="toilets" name="toilets" type="number" min="0" max="500" value="{{ $v('toilets') }}"></div>
      <div><label for="condition">{{ __('site.rt_condition') }}</label><select id="condition" name="condition"><option value="">—</option>@foreach (['new', 'good', 'fair', 'needs_work'] as $c)<option value="{{ $c }}" @selected($v('condition') === $c)>{{ __('site.prw_cond_'.$c) }}</option>@endforeach</select></div>
    </div>
    <div class="bz-checks">
      @foreach (['truck_access' => 'pr_truck', 'three_phase' => 'pr_three_phase', 'water' => 'pr_water', 'security' => 'pr_security', 'office' => 'pr_office', 'exclusive_viewings' => 'prw_exclusive'] as $k => $label)
        <input type="hidden" name="{{ $k }}" value="0"><label><input type="checkbox" name="{{ $k }}" value="1" @checked($chk($k, $k === 'exclusive_viewings'))> {{ __('site.'.$label) }}</label>
      @endforeach
    </div>
    <label for="floor_capacity">{{ __('site.pr_floor_capacity') }}</label><input id="floor_capacity" name="floor_capacity" maxlength="120" value="{{ $v('floor_capacity') }}">
    <label for="fire_safety">{{ __('site.pr_fire') }}</label><input id="fire_safety" name="fire_safety" maxlength="300" value="{{ $v('fire_safety') }}">
    <label for="accessibility">{{ __('site.prw_accessibility') }}</label><input id="accessibility" name="accessibility" maxlength="300" value="{{ $v('accessibility') }}">
    <label for="permitted_uses">{{ __('site.pr_uses') }}</label><input id="permitted_uses" name="permitted_uses" maxlength="500" value="{{ $v('permitted_uses') }}">
    <h2>{{ __('site.pr_price') }}</h2>
    <div class="bz-3">
      <div><label for="price_period">{{ __('site.prw_period') }}</label><select id="price_period" name="price_period">@foreach (['month', 'year', 'day', 'negotiable'] as $p)<option value="{{ $p }}" @selected(old('price_period', $l['price']['period'] ?? 'month') === $p)>{{ __('site.pr_per_'.$p) }}</option>@endforeach</select></div>
      <div><label for="rent">{{ __('site.pr_rent') }} (LKR)</label><input id="rent" name="rent" inputmode="decimal" value="{{ $pr('rent') }}"></div>
      <div><label for="deposit">{{ __('site.pr_deposit') }} (LKR)</label><input id="deposit" name="deposit" inputmode="decimal" value="{{ $pr('deposit') }}"></div>
      <div><label for="advance">{{ __('site.pr_advance') }} (LKR)</label><input id="advance" name="advance" inputmode="decimal" value="{{ $pr('advance') }}"></div>
      <div><label for="service_charge">{{ __('site.pr_service_charge') }} (LKR)</label><input id="service_charge" name="service_charge" inputmode="decimal" value="{{ $pr('service_charge') }}"></div>
      <div><label for="min_lease_months">{{ __('site.pr_min_lease') }}</label><input id="min_lease_months" name="min_lease_months" type="number" min="1" max="600" value="{{ $pr('min_lease_months') }}"></div>
      <div><label for="notice_days">{{ __('site.pr_notice') }}</label><input id="notice_days" name="notice_days" type="number" min="1" max="730" value="{{ $pr('notice_days') }}"></div>
      <div><label for="available_from">{{ __('site.pr_available_from') }}</label><input id="available_from" name="available_from" type="date" required value="{{ $v('available_from') }}"></div>
    </div>
    <label for="utilities">{{ __('site.pr_utilities') }}</label><input id="utilities" name="utilities" maxlength="300" value="{{ $pr('utilities') }}">
    <label for="taxes_note">{{ __('site.prw_taxes') }}</label><input id="taxes_note" name="taxes_note" maxlength="300" value="{{ $pr('taxes_note') }}">
    <label for="renewal_terms">{{ __('site.ls_renewal') }}</label><input id="renewal_terms" name="renewal_terms" maxlength="500" value="{{ $pr('renewal_terms') }}">
    @error('rent')<p class="error">{{ $message }}</p>@enderror
    <p class="muted">{{ __('site.bz_no_contact') }}</p>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>
@endsection
