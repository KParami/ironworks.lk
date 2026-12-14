@extends('site.layout')
@section('title', __('site.rt_bookings'))
@section('noindex', '1')
@section('content')
@include('site.business.rt._nav')
<h1>{{ __('site.rt_bookings') }}</h1>
@forelse ($bookings as $b)
  <a class="card bz-row" href="{{ route('site.biz.rt.booking', $b['id']) }}" id="booking-{{ $b['id'] }}">
    <span><strong>{{ $b['number'] }}</strong> · {{ $b['item']['title'] }}<br><span class="muted">{{ $b['start_date'] }} → {{ $b['end_date'] }} · × {{ $b['quantity'] }}
      · LKR {{ \App\Support\Money::format($b['rental_amount']) }} · {{ $b['site_district']['name'] ?? '' }}</span></span>
    <span class="pill {{ $b['status'] === 'requested' ? 'ok' : '' }}">{{ __('site.rt_bstatus_'.$b['status']) }}</span>
  </a>
@empty
  <div class="card" id="bookings-empty"><p>{{ __('site.rt_no_bookings') }}</p></div>
@endforelse
@endsection
