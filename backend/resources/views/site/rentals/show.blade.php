@extends('site.layout')
@section('title', $i['title'])
@section('description', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($i['description'] ?? ''))) ?: __('site.meta_description'), 155))
@section('content')
@php($M = \App\Support\Money::class)
<p><a href="{{ route('site.rentals.index') }}">← {{ __('site.rentals') }}</a></p>
<div class="detail">
<div class="d-main">
<article class="card d-hero">
  {{-- IW-132: a clearly labelled sample picture until sellers can upload real photos (same as the result cards). --}}
  <div class="d-thumb d-photo" aria-hidden="true"><img src="/img/site/photos/{{ \App\Support\SiteIcons::sample('rental', 0, $i['category']['code'] ?? null) }}.jpg" alt="" width="640" height="320"><span class="sample">{{ __('site.sample_pic') }}</span></div>
  <h1 lang="{{ $i['source_locale'] }}">{{ $i['title'] }}</h1>
  <p>{{ $i['provider']['name'] }}@if ($i['provider']['verification']) · <span class="sponsored">✓ {{ __('site.checked_by_team') }}</span>@endif</p>
  <p class="muted">{{ $i['category']['title'] }} · {{ $i['district']['name'] }}@if ($i['area']) · {{ $i['area'] }}@endif @if ($i['brand'] || $i['model']) · {{ trim($i['brand'].' '.$i['model']) }}@endif</p>
  <ul>
    <li>LKR {{ $M::format($i['rates']['day']) }} {{ __('site.per_day') }}</li>
    @if ($i['rates']['week'])<li>LKR {{ $M::format($i['rates']['week']) }} {{ __('site.per_week') }}</li>@endif
    @if ($i['rates']['month'])<li>LKR {{ $M::format($i['rates']['month']) }} {{ __('site.per_month') }}</li>@endif
    @if ($i['rates']['hour'])<li>LKR {{ $M::format($i['rates']['hour']) }} {{ __('site.per_hour') }}</li>@endif
    @if ($i['deposit'])<li>{{ __('site.deposit') }}: LKR {{ $M::format($i['deposit']) }}</li>@endif
    <li>{{ __('site.min_days', ['n' => $i['min_days']]) }}</li>
    <li>{{ __('site.operator_'.$i['operator']) }}@if ($i['delivery']) · {{ __('site.delivery_available') }}@endif</li>
  </ul>
  <p class="prewrap" lang="{{ $i['source_locale'] }}">{{ $i['description'] }}</p>
  @if ($i['specs'])<p class="prewrap muted">{{ $i['specs'] }}</p>@endif
  @if ($i['charges_note'])<p class="notice"><strong>{{ __('site.other_charges') }}:</strong> {{ $i['charges_note'] }}</p>@endif
  <p class="muted">{{ __('site.pay_provider_directly') }}</p>
</article>

</div>
<aside class="d-side">
<div class="card">
  <h2>{{ __('site.check_price') }}</h2>
  <form method="get" action="{{ route('site.rentals.show', $i['id']) }}">
    <label for="start">{{ __('site.from_date') }}</label><input id="start" name="start" type="date" min="{{ $today }}" value="{{ $q['start'] ?? '' }}" required>
    <label for="end">{{ __('site.to_date') }}</label><input id="end" name="end" type="date" min="{{ $today }}" value="{{ $q['end'] ?? '' }}" required>
    <label for="quantity">{{ __('site.quantity') }}</label><input id="quantity" name="quantity" type="number" min="1" max="50" value="{{ $q['quantity'] ?? 1 }}">
    <button class="btn secondary" type="submit">{{ __('site.check_price') }}</button>
  </form>
  @if ($priceError)<p class="error" role="alert">{{ $priceError }}</p>@endif
  @if ($price)
    <p id="price"><strong>{{ __('site.rental_total', ['amount' => $M::format($price['rental_amount']), 'days' => $price['days']]) }}</strong>
      @if ($price['deposit_amount'])<br>{{ __('site.deposit_to_provider', ['amount' => $M::format($price['deposit_amount'])]) }}@endif
      <br>{{ trans_choice('site.units_free', $price['available_units'], ['n' => $price['available_units']]) }}</p>
  @endif
</div>

@if ($price && $price['available_units'] > 0)
<div class="card">
  <h2>{{ __('site.book_this') }}</h2>
  @if (! $signedIn)
    <p><a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.sign_in_to_book') }}</a></p>
  @else
    @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
    <form method="post" action="{{ route('site.rentals.book', $i['id']) }}">@csrf
      <input type="hidden" name="start_date" value="{{ $q['start'] }}"><input type="hidden" name="end_date" value="{{ $q['end'] }}"><input type="hidden" name="quantity" value="{{ $q['quantity'] ?? 1 }}">
      @if ($i['delivery'])<label><input type="checkbox" name="delivery" value="1" @checked(old('delivery'))> {{ __('site.need_delivery') }}</label>@endif
      @if ($i['operator'] === 'optional')<label><input type="checkbox" name="with_operator" value="1" @checked(old('with_operator'))> {{ __('site.need_operator') }}</label>@endif
      <label for="site_district">{{ __('site.site_district') }}</label>
      <select id="site_district" name="site_district" required>
        @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('site_district', $i['district']['code']) === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
      </select>
      <label for="site_area">{{ __('site.area') }}</label><input id="site_area" name="site_area" maxlength="60" value="{{ old('site_area') }}">
      <label for="purpose">{{ __('site.rent_purpose') }}</label><textarea id="purpose" name="purpose" rows="3" maxlength="500" minlength="5" required>{{ old('purpose') }}</textarea>
      @error('purpose')<p class="error">{{ $message }}</p>@enderror
      <label for="site_access">{{ __('site.site_access') }}</label><input id="site_access" name="site_access" maxlength="500" value="{{ old('site_access') }}">
      <p class="muted">{{ __('site.request_privacy') }}</p>
      <button class="btn" type="submit">{{ __('site.send_booking_request') }}</button>
    </form>
  @endif
</div>
@endif
</aside>
</div>
@include('site.safety._menu', ['type' => 'rental_item', 'id' => $i['id'], 'ownerId' => $i['provider']['actor_id'], 'ownerName' => $i['provider']['name']])
@endsection
