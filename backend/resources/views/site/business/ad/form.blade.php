@extends('site.layout')
@section('title', $c['title'] ?? __('site.adw_new'))
@section('noindex', '1')
@section('content')
@include('site.business.ad._nav')
<h1>{{ $c['title'] ?? __('site.adw_new') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($c)
<div class="card" id="ad-status">
  <p>{{ $c['number'] }} · <span class="pill">{{ __('site.adw_st_'.$c['status']) }}</span> · LKR {{ \App\Support\Money::format($c['price']) }}
    @if ((float) $c['discount'] > 0) ({{ __('site.adw_discount', ['amount' => \App\Support\Money::format($c['discount'])]) }})@endif
    · {{ __('site.adw_stats', ['views' => $c['stats']['impressions'], 'clicks' => $c['stats']['clicks']]) }}</p>
  @if ($c['message'])<p class="notice">{{ __('site.prw_staff_note') }}: {{ $c['message'] }}</p>@endif
  @if (! $c['has_creative'] && in_array($c['status'], ['draft', 'rejected'], true))<p class="notice" id="needs-picture">{{ __('site.adw_picture_in_app') }}</p>@endif
  @if ($c['invoice_id'])<p><a href="{{ route('site.biz.invoice', $c['invoice_id']) }}" id="go-invoice">{{ __('site.adw_see_invoice') }}</a></p>@endif
  <div class="bz-actions">
    @if (in_array($c['status'], ['draft', 'rejected'], true))<form method="post" action="{{ route('site.biz.ad.act', [$c['id'], 'submit']) }}">@csrf <button class="btn" type="submit">{{ __('site.adw_submit') }}</button></form>@endif
    @if ($c['status'] === 'active')<form method="post" action="{{ route('site.biz.ad.act', [$c['id'], 'pause']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.adw_pause') }}</button></form>@endif
    @if ($c['status'] === 'paused')<form method="post" action="{{ route('site.biz.ad.act', [$c['id'], 'resume']) }}">@csrf <button class="btn" type="submit">{{ __('site.adw_resume') }}</button></form>@endif
    @if (in_array($c['status'], ['draft', 'submitted', 'rejected'], true))<form method="post" action="{{ route('site.biz.ad.act', [$c['id'], 'cancel']) }}">@csrf <button class="link" type="submit">{{ __('site.adw_cancel') }}</button></form>@endif
  </div>
</div>
@endif

@if (! $c || in_array($c['status'], ['draft', 'rejected'], true))
<div class="card">
  <p class="muted">{{ __('site.adw_rules', ['min' => $rules['min_days'], 'max' => $rules['max_days'], 'from' => $rules['discount_from_days'], 'pct' => $rules['discount_percent']]) }}</p>
  @if ($placements === [])
    <p id="no-placements">{{ __('site.adw_no_placements') }}</p>
  @else
  <form method="post" action="{{ $c ? route('site.biz.ad.update', $c['id']) : route('site.biz.ad.store') }}">@csrf
    <label for="placement">{{ __('site.adw_placement') }}</label>
    <select id="placement" name="placement" required>@foreach ($placements as $p)<option value="{{ $p['code'] }}" @selected(old('placement', $c['placement'] ?? '') === $p['code'])>{{ $p['name'] }} — LKR {{ \App\Support\Money::format($p['price_per_day']) }} {{ __('site.per_day') }} · {{ $p['size'] }}</option>@endforeach</select>
    <label for="title">{{ __('site.adw_title') }}</label><input id="title" name="title" required minlength="2" maxlength="120" value="{{ old('title', $c['title'] ?? '') }}">
    <div class="bz-3">
      @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)
        <div><label for="h-{{ $code }}">{{ __('site.adw_headline') }} ({{ $name }})</label><input id="h-{{ $code }}" name="headline[{{ $code }}]" maxlength="60" value="{{ old('headline.'.$code, $c['headline'][$code] ?? '') }}"></div>
      @endforeach
      @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)
        <div><label for="b-{{ $code }}">{{ __('site.adw_body') }} ({{ $name }})</label><input id="b-{{ $code }}" name="body[{{ $code }}]" maxlength="140" value="{{ old('body.'.$code, $c['body'][$code] ?? '') }}"></div>
      @endforeach
    </div>
    <label for="link_url">{{ __('site.adw_link') }}</label><input id="link_url" name="link_url" maxlength="300" placeholder="https://" value="{{ old('link_url', $c['link_url'] ?? '') }}">
    @error('link_url')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-3">
      <div><label for="start_on">{{ __('site.adw_start') }}</label><input id="start_on" type="date" name="start_on" required value="{{ old('start_on', $c['start_on'] ?? '') }}"></div>
      <div><label for="end_on">{{ __('site.adw_end') }}</label><input id="end_on" type="date" name="end_on" required value="{{ old('end_on', $c['end_on'] ?? '') }}"></div>
    </div>
    @php($chosen = old('districts', $c['districts'] ?? []))
    <fieldset class="bz-checks"><legend>{{ __('site.adw_districts') }}</legend>
      @foreach ($districts as $code => $d)<label><input type="checkbox" name="districts[]" value="{{ $code }}" @checked(in_array($code, $chosen, true))> {{ $d[app()->getLocale()] ?? $d['en'] }}</label>@endforeach
    </fieldset>
    <p class="muted">{{ __('site.adw_price_server') }}</p>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
  @endif
</div>
@endif
@endsection
