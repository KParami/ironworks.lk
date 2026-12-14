@extends('site.layout')
@section('title', __('site.prw_leases'))
@section('noindex', '1')
@section('content')
@include('site.business.pr._nav')
<h1>{{ __('site.prw_leases') }}</h1>
@forelse ($leases as $l)
  <a class="card bz-row" href="{{ route('site.biz.pr.lease', $l['id']) }}" id="lease-{{ $l['id'] }}">
    <span><strong>{{ $l['listing']['title'] }}</strong><br><span class="muted">{{ $l['number'] }} · {{ $l['other_party'] }} · {{ $l['start_date'] }} → {{ $l['end_date'] }}</span></span>
    <span class="pill {{ $l['status'] === 'accepted' ? 'ok' : '' }}">{{ __('site.ls_status_'.$l['status']) }}</span>
  </a>
@empty
  <div class="card" id="leases-empty"><p>{{ __('site.ls_none') }}</p></div>
@endforelse
@endsection
