@extends('site.layout')
@section('title', __('site.hw_orders'))
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
<h1>{{ __('site.hw_orders') }}</h1>
@forelse ($orders as $o)
  <a class="card bz-row" href="{{ route('site.biz.hw.order', $o['id']) }}" id="order-{{ $o['id'] }}">
    <span><strong>{{ $o['number'] }}</strong> · {{ $o['product']['name'] ?? ($o['rfq']['number'] ?? '') }}<br>
      <span class="muted">{{ $o['quantity'] }} {{ __('site.unit_'.$o['unit']) }} · LKR {{ \App\Support\Money::format($o['total']) }} · {{ $o['site_district']['name'] ?? '' }}</span></span>
    <span class="pill {{ $o['status'] === 'placed' ? 'ok' : '' }}">{{ __('site.ostatus_'.$o['status']) }}</span>
  </a>
@empty
  <div class="card" id="orders-empty"><p>{{ __('site.no_orders_yet') }}</p></div>
@endforelse
@endsection
