@extends('site.layout')
@section('title', $l['title'])
@section('description', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($l['description'] ?? ''))) ?: __('site.meta_description'), 155))
@section('content')
@php($M = \App\Support\Money::class)
@php($p = $l['price'])
@php($money = fn ($v) => $v === null ? __('site.pr_ask_owner') : 'LKR '.$M::format($v))
<p><a href="{{ route('site.property.index') }}">← {{ __('site.pr_nav') }}</a></p>
<div class="detail">
<div class="d-main">
<div class="card d-hero">
  {{-- IW-132: a clearly labelled sample picture until sellers can upload real photos (same as the result cards). --}}
  <div class="d-thumb d-photo" aria-hidden="true"><img src="/img/site/photos/{{ \App\Support\SiteIcons::sample('property', 0, $l['category']['code'] ?? null) }}.jpg" alt="" width="640" height="320"><span class="sample">{{ __('site.sample_pic') }}</span></div>
  <h1>{{ $l['title'] }}</h1>
  <p class="muted">{{ $l['number'] }} · {{ $l['category']['title'] }} · @if ($l['for_rent']){{ __('site.pr_rent') }}@endif @if ($l['for_rent'] && $l['for_lease'])·@endif @if ($l['for_lease']){{ __('site.pr_lease') }}@endif</p>
  <p>{{ $l['town'] }}, {{ $l['district']['name'] }} — <em>{{ __('site.pr_approx') }}</em></p>
  <p>{{ $l['owner']['name'] }} ({{ $l['lister'] === 'agent' ? __('site.pr_agent') : __('site.pr_owner') }})@if ($l['owner']['verification']) · <span class="sponsored">✓ {{ __('site.pr_checked') }}</span>@endif</p>
  <p class="prewrap">{{ $l['description'] }}</p>
</div>
<div class="card">
  <h2>{{ __('site.pr_price') }}</h2>
  <p><strong>@if ($p['rent'])LKR {{ $M::format($p['rent']) }} / {{ __('site.pr_per_'.$p['period']) }}@else{{ __('site.pr_per_negotiable') }}@endif</strong></p>
  <ul>
    <li>{{ __('site.pr_deposit') }}: {{ $money($p['deposit']) }}</li>
    <li>{{ __('site.pr_advance') }}: {{ $money($p['advance']) }}</li>
    <li>{{ __('site.pr_service_charge') }}: {{ $money($p['service_charge']) }}</li>
    <li><strong>{{ __('site.pr_upfront') }}: {{ $money($p['upfront_known']) }}</strong></li>
    @if ($p['utilities'])<li>{{ __('site.pr_utilities') }}: {{ $p['utilities'] }}</li>@endif
    @if ($p['min_lease_months'])<li>{{ __('site.pr_min_lease') }}: {{ $p['min_lease_months'] }}</li>@endif
    @if ($p['notice_days'])<li>{{ __('site.pr_notice') }}: {{ $p['notice_days'] }}</li>@endif
  </ul>
  <p class="muted">{{ __('site.pr_unknown_costs') }}</p>
</div>
<div class="card">
  <h2>{{ __('site.pr_facilities') }}</h2>
  <ul>
    <li>{{ __('site.pr_floor_area') }}: {{ $l['floor_area'] }} {{ $l['area_unit'] }}</li>
    @if ($l['clear_height_m'])<li>{{ __('site.pr_clear_height') }}: {{ $l['clear_height_m'] }} m</li>@endif
    @if ($l['road_width_ft'])<li>{{ __('site.pr_road') }}: {{ $l['road_width_ft'] }} ft</li>@endif
    <li>{{ __('site.pr_truck') }}: {{ $l['truck_access'] ? __('site.yes') : __('site.no') }} · {{ __('site.pr_docks') }}: {{ $l['loading_docks'] }}</li>
    <li>{{ __('site.pr_three_phase') }}: {{ $l['three_phase'] ? __('site.yes') : __('site.no') }}@if ($l['power_kva']) · {{ $l['power_kva'] }} kVA @endif</li>
    <li>{{ __('site.pr_water') }}: {{ $l['water'] ? __('site.yes') : __('site.no') }} · {{ __('site.pr_security') }}: {{ $l['security'] ? __('site.yes') : __('site.no') }} · {{ __('site.pr_office') }}: {{ $l['office'] ? __('site.yes') : __('site.no') }}</li>
    @if ($l['floor_capacity'])<li>{{ __('site.pr_floor_capacity') }}: {{ $l['floor_capacity'] }}</li>@endif
    @if ($l['fire_safety'])<li>{{ __('site.pr_fire') }}: {{ $l['fire_safety'] }}</li>@endif
    @if ($l['permitted_uses'])<li>{{ __('site.pr_uses') }}: {{ $l['permitted_uses'] }}</li>@endif
    <li>{{ __('site.pr_available_from') }}: {{ $l['available_from'] }}</li>
  </ul>
  <p class="muted">{{ __('site.pr_no_guarantee') }}</p>
</div>
</div>
<aside class="d-side">
@if (! in_array($l['occupancy'], ['leased', 'unavailable'], true))
<div class="card" id="ask">
  <h2>{{ __('site.pr_ask') }}</h2>
  @if (! $signedIn)
    <p><a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.pr_sign_in_to_ask') }}</a></p>
  @else
    @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
    <form method="post" action="{{ route('site.property.inquire', $l['id']) }}">@csrf
      <label for="purpose">{{ __('site.pr_purpose') }}</label>
      <select id="purpose" name="purpose" required>
        @if ($l['for_rent'])<option value="rent">{{ __('site.pr_rent') }}</option>@endif
        @if ($l['for_lease'])<option value="lease" @selected(! $l['for_rent'])>{{ __('site.pr_lease') }}</option>@endif
      </select>
      <label for="intended_use">{{ __('site.pr_intended_use') }}</label><input id="intended_use" name="intended_use" minlength="3" maxlength="300" required value="{{ old('intended_use') }}">
      <label for="area_needed">{{ __('site.pr_area_needed') }} ({{ $l['area_unit'] }})</label><input id="area_needed" name="area_needed" inputmode="decimal" value="{{ old('area_needed') }}">
      <label for="move_in">{{ __('site.pr_move_in') }}</label><input id="move_in" name="move_in" type="date" min="{{ $today }}" value="{{ old('move_in') }}">
      <label for="duration_months">{{ __('site.pr_months') }}</label><input id="duration_months" name="duration_months" type="number" min="1" max="600" value="{{ old('duration_months') }}">
      <label for="budget">{{ __('site.pr_budget') }}</label><input id="budget" name="budget" inputmode="decimal" pattern="\d{1,11}(\.\d{1,2})?" value="{{ old('budget') }}">
      <label for="message">{{ __('site.pr_message') }}</label><textarea id="message" name="message" rows="3" maxlength="2000">{{ old('message') }}</textarea>
      <p class="muted">{{ __('site.pr_privacy') }}</p>
      <button class="btn" type="submit">{{ __('site.pr_send') }}</button>
    </form>
  @endif
</div>
@endif
</aside>
</div>
@include('site.safety._menu', ['type' => 'property_listing', 'id' => $l['id'], 'ownerId' => $l['owner']['actor_id'], 'ownerName' => $l['owner']['name']])
@endsection
