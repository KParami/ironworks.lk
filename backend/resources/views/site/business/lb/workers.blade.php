@extends('site.layout')
@section('title', __('site.lw_workers'))
@section('noindex', '1')
@section('content')
@include('site.business.lb._nav')
<div class="pt-head"><h1>{{ __('site.lw_workers') }}</h1><a class="btn" href="{{ route('site.biz.lb.worker.new') }}">{{ __('site.lw_add_worker') }}</a></div>
<p class="muted">{{ __('site.lw_workers_help') }}</p>
@forelse ($workers as $w)
  <a class="card bz-row" href="{{ route('site.biz.lb.worker', $w['id']) }}" id="worker-{{ $w['id'] }}">
    <span><strong>{{ $w['name'] }}</strong><br><span class="muted">{{ collect($w['skills'])->pluck('title')->implode(', ') }}
      @if ($w['day_rate']) · LKR {{ \App\Support\Money::format($w['day_rate']) }} {{ __('site.per_day') }}@endif</span></span>
    <span class="pill {{ $w['active'] ? 'ok' : '' }}">{{ $w['active'] ? __('site.lw_active') : __('site.lw_inactive') }}</span>
  </a>
@empty
  <div class="card" id="workers-empty"><p>{{ __('site.lw_no_workers') }}</p></div>
@endforelse
@endsection
