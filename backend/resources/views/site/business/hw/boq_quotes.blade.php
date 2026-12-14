@extends('site.layout')
@section('title', __('site.hw_boq_quotes'))
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
<h1>{{ __('site.hw_boq_quotes') }}</h1>
@forelse ($quotes as $q)
  <a class="card bz-row" href="{{ route('site.biz.hw.boq.thread', $q['id']) }}" id="mq-{{ $q['id'] }}">
    <span><strong>{{ $q['rfq']['title'] }}</strong><br><span class="muted">{{ $q['number'] }} · {{ $q['rfq']['number'] }} · {{ __('site.mq_version', ['n' => $q['current_version']]) }}
      @if ($q['total']) · LKR {{ \App\Support\Money::format($q['total']) }}@endif</span></span>
    <span class="pill">{{ __('site.mq_st_'.$q['status']) }}</span>
  </a>
@empty
  <div class="card" id="mq-empty"><p>{{ __('site.bz_quotes_empty') }}</p></div>
@endforelse
@endsection
