@extends('site.layout')
@section('title', __('site.lw_offers'))
@section('noindex', '1')
@section('content')
@include('site.business.lb._nav')
<h1>{{ __('site.lw_offers') }}</h1>
@forelse ($offers as $o)
  <div class="card bz-row" id="loffer-{{ $o['id'] }}">
    <span><strong>{{ $o['request']['title'] }}</strong><br><span class="muted">{{ $o['request']['number'] }} · {{ $o['request']['start_date'] }} · LKR {{ \App\Support\Money::format($o['total']) }}</span></span>
    <span class="bz-actions"><span class="pill">{{ __('site.lw_ostatus_'.$o['status']) }}</span>
      <a href="{{ route('site.biz.lb.request', $o['request']['id']) }}">{{ __('site.bz_open') }}</a>
      @if ($o['status'] === 'accepted')<a href="{{ route('site.biz.lb.work', $o['request']['id']) }}">{{ __('site.lab_work') }}</a>@endif</span>
  </div>
@empty
  <div class="card" id="offers-empty"><p>{{ __('site.lw_no_offers') }}</p></div>
@endforelse
@endsection
