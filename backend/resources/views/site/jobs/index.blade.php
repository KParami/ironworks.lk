@extends('site.layout')
@section('title', __('site.jb_nav'))
@section('content')
@include('site.partials.shop-head', ['title' => __('site.jb_nav'), 'intro' => __('site.jb_intro'), 'photo' => 'welder', 'action' => route('site.jobs.index'), 'max' => 80])
<p class="card" id="nofee"><strong>{{ __('site.jb_no_fee') }}</strong></p>
{{-- IW-139: filters beside the results (folded on phones), same fields as before --}}
<div class="mt-layout">
<aside class="mt-side"><details class="mt-filters" open><summary>{{ __('site.mt_filters') }}</summary>
<form method="get" action="{{ route('site.jobs.index') }}" class="mt-fform">
  @if (($filters['q'] ?? '') !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
  <div class="f">
  <label for="skill">{{ __('site.jb_skill') }}</label>
  <select id="skill" name="skill">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($skills as $s)<option value="{{ $s['code'] }}" @selected(($filters['skill'] ?? '') === $s['code'])>{{ $s['title'] }}</option>@endforeach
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
  <label for="employment_type">{{ __('site.jb_type') }}</label>
  <select id="employment_type" name="employment_type">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($types as $ty)<option value="{{ $ty }}" @selected(($filters['employment_type'] ?? '') === $ty)>{{ __('site.jb_t_'.$ty) }}</option>@endforeach
  </select>
  </div>
  <div class="f f-btn"><button class="btn" type="submit">{{ __('site.mt_apply') }}</button></div>
</form></details></aside>
<div class="mt-main">
@if ($items === [])
  <p class="card">{{ __('site.jb_none') }}</p>
@else
  <div class="mt-bar"><strong>{{ __('site.mt_results', ['n' => method_exists($page, 'total') ? $page->total() : count($items)]) }}</strong></div>
  @include('site.partials.ad-slot', ['slotPhoto' => 'welding'])
  <div class="mt-grid">
  @foreach ($items as $v)
    @php
      $href = route('site.jobs.show', $v['id']);
    @endphp
    <article class="card lcard">
      @include('site.partials.card-photo', ['href' => $href, 'tag' => __('site.jb_t_'.$v['employment_type']), 'photo' => \App\Support\SiteIcons::sample('job', $loop->index)])
      <div class="lc-body">
        <h2><a href="{{ $href }}">{{ $v['title'] }}</a></h2>
        <p class="lc-meta"><svg class="ic"><use href="#i-store"/></svg><span>{{ $v['employer']['name'] }}@if ($v['employer']['verification']) <span class="vchip">✓ {{ __('site.jb_verified') }}</span>@endif</span></p>
        <p class="lc-meta"><svg class="ic"><use href="#i-pin"/></svg><span>{{ $v['town'] }}, {{ $v['district']['name'] }} · {{ __('site.jb_t_'.$v['employment_type']) }}</span></p>
        <div class="lc-foot"><strong>@include('site.jobs._pay', ['v' => $v])</strong></div>
      </div>
    </article>
  @endforeach
  </div>
  @include('site.partials.pager', ['page' => $page, 'preview' => $preview ?? null])
@endif
</div>
</div>
@endsection
