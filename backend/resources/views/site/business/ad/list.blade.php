@extends('site.layout')
@section('title', __('site.adw_ads'))
@section('noindex', '1')
@section('content')
@include('site.business.ad._nav')
<div class="pt-head"><h1>{{ __('site.adw_ads') }}</h1>@if ($on)<a class="btn" href="{{ route('site.biz.ad.new') }}">{{ __('site.adw_new') }}</a>@endif</div>
<p class="muted">{{ __('site.sponsored_note') }}</p>
@if (! $on)<div class="notice" id="ads-off">{{ __('site.pt_module_off') }}</div>@endif
@forelse ($campaigns as $c)
  <a class="card bz-row" href="{{ route('site.biz.ad', $c['id']) }}" id="ad-{{ $c['id'] }}">
    <span><strong>{{ $c['title'] }}</strong><br><span class="muted">{{ $c['number'] }} · {{ $c['placement_name'] }} · {{ $c['start_on'] }} → {{ $c['end_on'] }}
      · LKR {{ \App\Support\Money::format($c['price']) }} · {{ __('site.adw_stats', ['views' => $c['stats']['impressions'], 'clicks' => $c['stats']['clicks']]) }}</span></span>
    <span class="pill">{{ __('site.adw_st_'.$c['status']) }}</span>
  </a>
@empty
  <div class="card" id="ads-empty"><p>{{ __('site.adw_none') }}</p></div>
@endforelse
@endsection
