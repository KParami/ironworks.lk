@extends('site.layout')
@section('title', $q['number'])
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
@php($r = $q['rfq'])
<div class="card">
  <p class="muted">{{ $q['number'] }} · {{ $r['number'] }}</p>
  <h1>{{ $r['title'] }} <span class="pill">{{ __('site.mq_st_'.$q['status']) }}</span></h1>
  <p><a href="{{ route('site.biz.hw.boq.request', $r['id']) }}">{{ __('site.bz_open') }}</a>@if ($orderId) · <a href="{{ route('site.biz.hw.order', $orderId) }}" id="go-order">{{ __('site.mq_view_order') }}</a>@endif</p>
  @if ($r['site_access'])<p><strong>{{ __('site.rfq_site') }}:</strong> {{ $r['site_access'] }}</p>@endif
  @foreach (array_reverse($q['versions']) as $v)
    <details @if ($loop->first) open @endif><summary>{{ __('site.mq_version', ['n' => $v['version']]) }} · {{ \Illuminate\Support\Carbon::parse($v['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}</summary>
      @include('site.rfqs._version', ['v' => $v, 'r' => $r])</details>
  @endforeach
</div>
<div class="card" id="mq-messages"><h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.bz_messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : __('site.bz_customer') }}</strong> · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('site.biz.hw.boq.message', $q['id']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'material_quote', 'id' => $q['id'], 'biz' => true])
@endsection
