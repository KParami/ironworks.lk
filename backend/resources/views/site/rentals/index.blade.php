@extends('site.layout')
@section('title', __('site.rentals'))
@section('content')
@include('site.partials.shop-head', ['title' => __('site.rentals'), 'intro' => __('site.rentals_intro'), 'photo' => 'welding-machine', 'action' => route('site.rentals.index'), 'max' => 60])
{{-- IW-139: filters beside the results (folded on phones), same fields as before --}}
<div class="mt-layout">
<aside class="mt-side"><details class="mt-filters" open><summary>{{ __('site.mt_filters') }}</summary>
<form method="get" action="{{ route('site.rentals.index') }}" class="mt-fform">
  @if (($filters['q'] ?? '') !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
  <div class="f">
  <label for="category">{{ __('site.equipment_type') }}</label>
  <select id="category" name="category">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($families as $f)
      <optgroup label="{{ $f['title'] }}">
        @foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(($filters['category'] ?? '') === $c['code'])>{{ $c['title'] }}</option>@endforeach
      </optgroup>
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
  <label for="start">{{ __('site.from_date') }}</label><input id="start" name="start" type="date" value="{{ $filters['start'] ?? '' }}">
  </div>
  <div class="f">
  <label for="end">{{ __('site.to_date') }}</label><input id="end" name="end" type="date" value="{{ $filters['end'] ?? '' }}">
  </div>
  <div class="f f-btn"><button class="btn" type="submit">{{ __('site.mt_apply') }}</button></div>
</form></details></aside>
<div class="mt-main">
@if ($items === [])
  <p class="card">{{ __('site.no_rentals') }}</p>
@else
  <div class="mt-bar"><strong>{{ __('site.mt_results', ['n' => method_exists($page, 'total') ? $page->total() : count($items)]) }}</strong></div>
  @include('site.partials.ad-slot', ['slotPhoto' => 'welding'])
  <div class="mt-grid">
  @foreach ($items as $i)
    @php
      $href = route('site.rentals.show', array_filter(['itemId' => $i['id'], 'start' => $filters['start'] ?? null, 'end' => $filters['end'] ?? null]));
    @endphp
    <article class="card lcard">
      @include('site.partials.card-photo', ['href' => $href, 'tag' => $i['category']['title'], 'photo' => \App\Support\SiteIcons::sample('rental', $loop->index, $i['category']['code'] ?? null)])
      <div class="lc-body">
        <h2><a href="{{ $href }}">{{ $i['title'] }}</a></h2>
        <p class="lc-meta"><svg class="ic"><use href="#i-store"/></svg><span>{{ $i['provider']['name'] }}@if ($i['provider']['verification']) <span class="vchip">✓ {{ __('site.checked_by_team') }}</span>@endif</span></p>
        <p class="lc-meta"><svg class="ic"><use href="#i-pin"/></svg><span>{{ $i['district']['name'] }}@if ($i['area']) · {{ $i['area'] }}@endif</span></p>
        <div class="lc-foot"><strong>LKR {{ \App\Support\Money::format($i['rates']['day']) }} <small>{{ __('site.per_day') }}</small></strong>
          @isset($i['available_units'])<span class="chip ok">{{ trans_choice('site.units_free', $i['available_units'], ['n' => $i['available_units']]) }}</span>@endisset</div>
      </div>
    </article>
  @endforeach
  </div>
  @include('site.partials.pager', ['page' => $page, 'preview' => $preview ?? null])
@endif
</div>
</div>
@endsection
