@extends('site.layout')
@section('title', __('site.bz_requests'))
@section('noindex', '1')
@section('content')
@include('site.business._nav')
<h1>{{ __('site.bz_requests') }}</h1>
<p class="muted">{{ __('site.bz_requests_intro') }}</p>
@if ($error !== null)
  <div class="notice" role="status" id="feed-blocked">{{ __('errors.'.$error) }} <a href="{{ route('site.biz.profile') }}">{{ __('site.bz_profile') }}</a></div>
@elseif ($items === [])
  <div class="card" id="feed-empty"><p>{{ __('site.bz_requests_empty') }}</p></div>
@else
  @foreach ($items as $r)
    <a class="card bz-row" href="{{ route('site.biz.request', $r['id']) }}" id="req-{{ $r['id'] }}">
      <span><strong>{{ $r['title'] }}</strong><br>
        <span class="muted">{{ $r['category_title'] }} · {{ $r['district']['name'] }}@if ($r['area']), {{ $r['area'] }}@endif · {{ __('site.timing_'.$r['timing']) }}</span></span>
      <span>@if ($r['my_quote_status'])<span class="pill">{{ __('site.bz_qstatus_'.$r['my_quote_status']) }}</span>@else<span class="pill ok">{{ __('site.bz_new') }}</span>@endif</span>
    </a>
  @endforeach
  {{ $page->links() }}
@endif
@endsection
