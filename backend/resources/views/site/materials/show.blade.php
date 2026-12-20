@extends('site.layout')
@section('title', $p['name'])
@section('description', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($p['description'] ?? ''))) ?: __('site.meta_description'), 155))
@section('content')
@php($M = \App\Support\Money::class)
<p><a href="{{ route('site.materials.index') }}">← {{ __('site.materials') }}</a></p>
<div class="detail">
<div class="d-main">
<article class="card d-hero">
  {{-- IW-132: a clearly labelled sample picture until sellers can upload real photos (same as the result cards). --}}
  <div class="d-thumb d-photo" aria-hidden="true"><img src="/img/site/photos/{{ \App\Support\SiteIcons::sample('material', 0, $p['category']['code'] ?? null) }}.jpg" alt="" width="640" height="320"><span class="sample">{{ __('site.sample_pic') }}</span></div>
  <h1 lang="{{ $p['source_locale'] }}">{{ $p['name'] }}</h1>
  <p>{{ $p['supplier']['name'] }}@if ($p['supplier']['verification']) · <span class="sponsored">✓ {{ __('site.checked_by_team') }}</span>@endif</p>
  <p><strong>@if ($p['pricing'] === 'fixed')LKR {{ $M::format($p['price']) }} / {{ __('site.unit_'.$p['unit']) }}@else{{ __('site.ask_for_price') }}@endif</strong> · {{ __('site.stock_'.$p['stock_status']) }}</p>
  <ul>
    @if ($p['brand'])<li>{{ __('site.brand') }}: {{ $p['brand'] }}</li>@endif
    @foreach ((array) $p['attributes'] as $k => $v)<li>{{ __('site.attr_'.$k) }}: {{ $v }}</li>@endforeach
    <li>{{ __('site.min_order') }}: {{ $p['min_order'] }} {{ __('site.unit_'.$p['unit']) }}</li>
    <li>{{ $p['district']['name'] }}@if ($p['area']) · {{ $p['area'] }}@endif</li>
    <li>@if ($p['delivery_fee'] !== null){{ __('site.delivery_fee') }}: LKR {{ $M::format($p['delivery_fee']) }}@else{{ __('site.collection_only') }}@endif @if (! $p['collect']) · {{ __('site.delivery_only') }}@endif</li>
    @if ($p['delivery_note'])<li>{{ $p['delivery_note'] }}</li>@endif
  </ul>
  <p class="prewrap" lang="{{ $p['source_locale'] }}">{{ $p['description'] }}</p>
  <p class="muted">{{ __('site.pay_supplier_directly') }}</p>
</article>
</div>
<aside class="d-side">
@if ($p['pricing'] === 'fixed' && $p['stock_status'] !== 'out')
<div class="card">
  <h2>{{ __('site.order_this') }}</h2>
  <form method="get" action="{{ route('site.materials.show', $p['id']) }}">
    <label for="qq">{{ __('site.quantity') }} ({{ __('site.unit_'.$p['unit']) }})</label>
    <input id="qq" name="quantity" inputmode="decimal" pattern="\d{1,11}(\.\d{1,3})?" value="{{ $q['quantity'] ?? $p['min_order'] }}" required>
    <label for="ff">{{ __('site.how_receive') }}</label>
    <select id="ff" name="fulfilment">
      @if ($p['collect'])<option value="collect" @selected(($q['fulfilment'] ?? '') === 'collect')>{{ __('site.collect_myself') }}</option>@endif
      @if ($p['delivery_fee'] !== null)<option value="deliver" @selected(($q['fulfilment'] ?? '') === 'deliver')>{{ __('site.deliver_to_site') }}</option>@endif
    </select>
    <button class="btn secondary" type="submit">{{ __('site.see_total') }}</button>
  </form>
  @if ($total)
    <p id="total">{{ __('site.goods') }}: LKR {{ $M::format($total['goods']) }}@if ($total['fee'] !== '0.00') · {{ __('site.delivery_fee') }}: LKR {{ $M::format($total['fee']) }}@endif
      <br><strong>{{ __('site.total') }}: LKR {{ $M::format($total['total']) }}</strong></p>
    @if (! $signedIn)
      <p><a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.sign_in_to_order') }}</a></p>
    @else
      @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
      <form method="post" action="{{ route('site.materials.place', $p['id']) }}">@csrf
        <input type="hidden" name="quantity" value="{{ $q['quantity'] }}"><input type="hidden" name="fulfilment" value="{{ $q['fulfilment'] ?? 'collect' }}">
        <label for="site_district">{{ __('site.site_district') }}</label>
        <select id="site_district" name="site_district" required>
          @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('site_district', $p['district']['code']) === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
        </select>
        <label for="site_area">{{ __('site.area') }}</label><input id="site_area" name="site_area" maxlength="60" value="{{ old('site_area') }}">
        <label for="needed_by">{{ __('site.needed_by') }}</label><input id="needed_by" name="needed_by" type="date" min="{{ $today }}" value="{{ old('needed_by') }}">
        <label for="note">{{ __('site.note_optional') }}</label><input id="note" name="note" maxlength="500" value="{{ old('note') }}">
        <p class="muted">{{ __('site.request_privacy') }}</p>
        <button class="btn" type="submit">{{ __('site.place_order') }}</button>
      </form>
    @endif
  @endif
</div>
@endif
</aside>
</div>
@include('site.safety._menu', ['type' => 'material_product', 'id' => $p['id'], 'ownerId' => $p['supplier']['actor_id'], 'ownerName' => $p['supplier']['name']])
@endsection
