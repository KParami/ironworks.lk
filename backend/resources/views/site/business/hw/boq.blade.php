@extends('site.layout')
@section('title', __('site.hw_boq'))
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
<h1>{{ __('site.hw_boq') }}</h1>
<p class="muted">{{ __('site.hw_boq_intro') }}</p>
@if ($error !== null)
  <div class="notice" id="boq-blocked">{{ __('errors.'.$error) }}</div>
@elseif ($items === [])
  <div class="card" id="boq-empty"><p>{{ __('site.hw_boq_empty') }}</p></div>
@else
  @foreach ($items as $r)
    <a class="card bz-row" href="{{ route('site.biz.hw.boq.request', $r['id']) }}" id="rfq-{{ $r['id'] }}">
      <span><strong>{{ $r['title'] }}</strong><br><span class="muted">{{ $r['number'] }} · {{ $r['district']['name'] }}@if ($r['town']), {{ $r['town'] }}@endif ·
        {{ trans_choice('site.hw_lines_n', count($r['items']), ['n' => count($r['items'])]) }} · {{ __('site.rfq_required_by') }}: {{ $r['required_by'] }}</span></span>
      <span>@if (isset($mine[$r['id']]))<span class="pill">{{ __('site.mq_st_'.$mine[$r['id']]) }}</span>@else<span class="pill ok">{{ __('site.bz_new') }}</span>@endif</span>
    </a>
  @endforeach
  {{ $page->links() }}
@endif
@endsection
