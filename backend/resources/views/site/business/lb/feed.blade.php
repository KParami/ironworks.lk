@extends('site.layout')
@section('title', __('site.lw_feed'))
@section('noindex', '1')
@section('content')
@include('site.business.lb._nav')
<h1>{{ __('site.lw_feed') }}</h1>
<p class="muted">{{ __('site.lw_feed_intro') }}</p>
@if ($error !== null)
  <div class="notice" id="feed-blocked">{{ __('errors.'.$error) }}</div>
@elseif ($items === [])
  <div class="card" id="feed-empty"><p>{{ __('site.lw_feed_empty') }}</p></div>
@else
  @foreach ($items as $r)
    <a class="card bz-row" href="{{ route('site.biz.lb.request', $r['id']) }}" id="lreq-{{ $r['id'] }}">
      <span><strong>{{ $r['title'] }}</strong>@if ($r['urgent']) <span class="pill">{{ __('site.lab_urgent') }}</span>@endif<br>
        <span class="muted">{{ collect($r['positions'])->map(fn ($p) => $p['quantity'].' × '.$p['title'])->implode(', ') }} · {{ $r['district']['name'] }}@if ($r['area']), {{ $r['area'] }}@endif
          · {{ $r['start_date'] }} → {{ $r['end_date'] }}</span></span>
      <span>@if (isset($mine[$r['id']]))<span class="pill">{{ __('site.lw_ostatus_'.$mine[$r['id']]) }}</span>@else<span class="pill ok">{{ __('site.bz_new') }}</span>@endif</span>
    </a>
  @endforeach
@endif
@endsection
