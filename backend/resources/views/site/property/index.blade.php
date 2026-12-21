@extends('site.layout')
@section('title', __('site.pr_nav'))
@section('content')
@php
  $M = \App\Support\Money::class;
@endphp
@include('site.partials.shop-head', ['title' => __('site.pr_nav'), 'intro' => __('site.pr_intro'), 'photo' => 'roofing', 'action' => route('site.property.index'), 'max' => 80])
{{-- IW-139: filters beside the results (folded on phones), same fields as before --}}
<div class="mt-layout">
<aside class="mt-side"><details class="mt-filters" open><summary>{{ __('site.mt_filters') }}</summary>
<form method="get" action="{{ route('site.property.index') }}" class="mt-fform">
  @if (($filters['q'] ?? '') !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
  <div class="f">
  <label for="category">{{ __('site.pr_type') }}</label>
  <select id="category" name="category">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($families as $f)
      <optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(($filters['category'] ?? '') === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>
    @endforeach
  </select>
  </div>
  <div class="f">
  <label for="district">{{ __('site.district') }}</label>
  <select id="district" name="district">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(($filters['district'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
  </select>
  </div>
  <div class="f">
  <label for="purpose">{{ __('site.pr_purpose') }}</label>
  <select id="purpose" name="purpose">
    <option value="">{{ __('site.any') }}</option>
    <option value="rent" @selected(($filters['purpose'] ?? '') === 'rent')>{{ __('site.pr_rent') }}</option>
    <option value="lease" @selected(($filters['purpose'] ?? '') === 'lease')>{{ __('site.pr_lease') }}</option>
  </select>
  </div>
  <div class="f">
  <label for="min_area">{{ __('site.pr_min_area') }}</label><input id="min_area" name="min_area" inputmode="decimal" value="{{ $filters['min_area'] ?? '' }}">
  </div>
  <div class="f f-check"><label><input type="checkbox" name="three_phase" value="1" @checked(! empty($filters['three_phase']))> {{ __('site.pr_three_phase') }}</label></div>
  <div class="f f-check"><label><input type="checkbox" name="truck_access" value="1" @checked(! empty($filters['truck_access']))> {{ __('site.pr_truck') }}</label></div>
  <div class="f f-btn"><button class="btn" type="submit">{{ __('site.mt_apply') }}</button></div>
</form></details></aside>
<div class="mt-main">
@if ($signedIn && $saveable !== [])
  <form method="post" action="{{ route('site.property.save-search') }}" class="card" id="save-search">@csrf
    @foreach ($saveable as $k => $v)<input type="hidden" name="filters[{{ $k }}]" value="{{ $v }}">@endforeach
    @error('saved')<p class="error" role="alert">{{ $message }}</p>@enderror
    <label for="ss-name">{{ __('site.pr_save_search') }}</label><input id="ss-name" name="name" minlength="2" maxlength="60" required>
    <label><input type="checkbox" name="alerts" value="1" checked> {{ __('site.pr_search_alerts') }}</label>
    <button class="btn secondary" type="submit">{{ __('site.pr_save_search_btn') }}</button>
  </form>
@endif
@error('compare')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($items === [])
  <p class="card">{{ __('site.pr_none') }}</p>
@else
  <form method="get" action="{{ route('site.property.compare') }}" id="compare">
  <p class="muted">{{ __('site.pr_compare_help') }} <button class="btn secondary" type="submit">{{ __('site.pr_compare') }}</button></p>
  <div class="mt-bar"><strong>{{ __('site.mt_results', ['n' => method_exists($page, 'total') ? $page->total() : count($items)]) }}</strong></div>
  @include('site.partials.ad-slot', ['slotPhoto' => 'steel'])
  <div class="mt-grid">
  @foreach ($items as $l)
    @php
      $href = route('site.property.show', $l['id']);
    @endphp
    <article class="card lcard">
      @include('site.partials.card-photo', ['href' => $href, 'tag' => $l['category']['title'], 'photo' => \App\Support\SiteIcons::sample('property', $loop->index)])
      <div class="lc-body">
        <h2><a href="{{ $href }}">{{ $l['title'] }}</a></h2>
        <p class="lc-meta"><svg class="ic"><use href="#i-pin"/></svg><span>{{ $l['town'] }}, {{ $l['district']['name'] }} · {{ $l['floor_area'] }} {{ $l['area_unit'] }}</span></p>
        <p class="lc-meta"><svg class="ic"><use href="#i-store"/></svg><span>{{ $l['owner']['name'] }}@if ($l['owner']['verification']) <span class="vchip">✓ {{ __('site.pr_checked') }}</span>@endif</span></p>
        <p class="lc-chips">@if ($l['for_rent'])<span class="chip ok">{{ __('site.pr_rent') }}</span>@endif @if ($l['for_lease'])<span class="chip ok">{{ __('site.pr_lease') }}</span>@endif</p>
        <div class="lc-foot"><strong>@if ($l['price']['rent'])LKR {{ $M::format($l['price']['rent']) }} <small>/ {{ __('site.pr_per_'.$l['price']['period']) }}</small>@else{{ __('site.pr_per_negotiable') }}@endif</strong></div>
        <label class="lc-cmp"><input type="checkbox" name="ids[]" value="{{ $l['id'] }}"> {{ __('site.pr_compare_this') }}</label>
      </div>
    </article>
  @endforeach
  </div>
  </form>
  @include('site.partials.pager', ['page' => $page, 'preview' => $preview ?? null])
@endif
</div>
</div>
@endsection
