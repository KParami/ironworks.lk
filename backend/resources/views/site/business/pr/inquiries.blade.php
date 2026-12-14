@extends('site.layout')
@section('title', __('site.prw_inquiries'))
@section('noindex', '1')
@section('content')
@include('site.business.pr._nav')
<h1>{{ __('site.prw_inquiries') }}</h1>
@forelse ($inquiries as $i)
  <a class="card bz-row" href="{{ route('site.biz.pr.inquiry', $i['id']) }}" id="inq-{{ $i['id'] }}">
    <span><strong>{{ $i['listing']['title'] }}</strong><br><span class="muted">{{ $i['number'] }} · {{ $i['seeker'] }}
      · {{ \Illuminate\Support\Carbon::parse($i['created_at'])->timezone('Asia/Colombo')->format('Y-m-d') }}</span></span>
    <span class="pill {{ $i['status'] === 'open' ? 'ok' : '' }}">{{ __('site.prw_iq_'.$i['status']) }}</span>
  </a>
@empty
  <div class="card" id="inquiries-empty"><p>{{ __('site.prw_no_inquiries') }}</p></div>
@endforelse
@endsection
