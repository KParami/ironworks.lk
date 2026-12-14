@extends('site.layout')
@section('title', __('site.prw_places'))
@section('noindex', '1')
@section('content')
@include('site.business.pr._nav')
<div class="pt-head"><h1>{{ __('site.prw_places') }}</h1><a class="btn" href="{{ route('site.biz.pr.listing.new') }}">{{ __('site.prw_add') }}</a></div>
<p class="muted">{{ __('site.prw_review_note') }}</p>
@forelse ($listings as $l)
  <a class="card bz-row" href="{{ route('site.biz.pr.listing', $l['id']) }}" id="place-{{ $l['id'] }}">
    <span><strong>{{ $l['title'] }}</strong><br><span class="muted">{{ $l['number'] }} · {{ $l['town'] }}, {{ $l['district']['name'] }}
      @if ($l['price']['rent']) · LKR {{ \App\Support\Money::format($l['price']['rent']) }} / {{ __('site.pr_per_'.$l['price']['period']) }}@endif</span></span>
    <span class="bz-actions"><span class="pill {{ $l['status'] === 'published' ? 'ok' : '' }}">{{ __('site.prw_st_'.$l['status']) }}</span>
      <span class="pill">{{ __('site.prw_occ_'.$l['occupancy']) }}</span></span>
  </a>
@empty
  <div class="card" id="places-empty"><p>{{ __('site.prw_none') }}</p></div>
@endforelse
@endsection
