@extends('site.layout')
@section('title', $r['number'])
@section('noindex', '1')
@section('content')
<p><a href="{{ route('site.rfqs.index') }}">← {{ __('site.rfq_mine') }}</a></p>
<div class="card">
  <h1>{{ $r['title'] }}</h1>
  <p class="muted">{{ $r['number'] }} · <strong id="status">{{ __('site.rfq_st_'.$r['status']) }}</strong> · {{ $r['town'] }}, {{ $r['district']['name'] }} · {{ __('site.rfq_required_by') }} {{ $r['required_by'] }} · {{ __('site.rfq_ful_'.$r['fulfilment']) }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <ol>@foreach ($r['items'] as $i)<li>{{ $i['description'] }} — {{ $i['quantity'] }} {{ __('site.unit_'.$i['unit']) }} <span class="muted">({{ $i['category']['title'] }})</span></li>@endforeach</ol>
  @if ($r['site_access'])<p class="muted">{{ __('site.rfq_site') }}: {{ $r['site_access'] }}</p>@endif
  @if ($r['order_id'] ?? null)<p><a class="btn" id="order-link" href="{{ route('site.materials.order', $r['order_id']) }}">{{ __('site.mq_view_order') }}</a></p>@endif
  @if ($r['status'] === 'open')
    <form method="post" action="{{ route('site.rfqs.act', [$r['id'], 'close']) }}" class="inline">@csrf <button class="btn secondary" type="submit">{{ __('site.rfq_close') }}</button></form>
  @endif
  @if (in_array($r['status'], ['open', 'closed'], true))
    <form method="post" action="{{ route('site.rfqs.act', [$r['id'], 'cancel']) }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.rfq_cancel') }}</button></form>
  @endif
</div>
<h2>{{ trans_choice('site.rfq_quotes', count($quotes), ['n' => count($quotes)]) }}</h2>
@if ($quotes === [])<p class="card">{{ __('site.rfq_no_quotes') }}</p>@endif
@foreach ($quotes as $q)
  @php($v = \Illuminate\Support\Arr::last($q['versions']))
  <div class="card" id="quote-{{ $q['id'] }}">
    <h3>{{ $q['supplier']['name'] }} · {{ __('site.mq_st_'.$q['status']) }} · {{ __('site.mq_version', ['n' => $v['version'] ?? 0]) }}</h3>
    @if ($v)@include('site.rfqs._version', ['v' => $v, 'r' => $r])@endif
    @if ($v && $q['status'] === 'active' && in_array($r['status'], ['open', 'closed'], true))
      <form method="post" action="{{ route('site.rfqs.act', [$r['id'], 'accept']) }}">@csrf
        <input type="hidden" name="version_id" value="{{ $v['id'] }}">
        <p class="muted">{{ __('site.mq_accept_help') }}</p>
        <button class="btn" type="submit">{{ __('site.mq_accept') }}</button>
      </form>
    @endif
    <p><a href="{{ route('site.rfqs.quote', $q['id']) }}">{{ __('site.mq_open') }}</a></p>
  </div>
@endforeach
@endsection
