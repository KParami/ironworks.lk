@extends('site.layout')
@section('title', __('site.bz_quotes'))
@section('noindex', '1')
@section('content')
@include('site.business._nav')
<h1>{{ __('site.bz_quotes') }}</h1>
@forelse ($quotes as $q)
  <div class="card bz-row" id="quote-{{ $q['id'] }}">
    <span><strong>{{ $q['request']['title'] }}</strong><br>
      <span class="muted">{{ $q['request']['number'] }} · {{ $q['request']['category_title'] }} · LKR {{ \App\Support\Money::format($q['amount']) }} · {{ __('site.valid_until', ['date' => $q['valid_until']]) }}</span></span>
    <span class="bz-actions"><span class="pill">{{ __('site.bz_qstatus_'.$q['status']) }}</span>
      <a href="{{ route('site.biz.request', $q['request_id']) }}">{{ __('site.bz_open') }}</a>
      <a href="{{ route('site.biz.quotes.thread', $q['id']) }}">{{ __('site.messages') }}@if ($q['unread'] > 0) ({{ __('site.unread', ['n' => $q['unread']]) }})@endif</a></span>
  </div>
@empty
  <div class="card" id="quotes-empty"><p>{{ __('site.bz_quotes_empty') }}</p></div>
@endforelse
@endsection
