@extends('site.layout')
@section('title', __('site.emw_vacancies'))
@section('noindex', '1')
@section('content')
@include('site.business.em._nav')
<div class="pt-head"><h1>{{ __('site.emw_vacancies') }}</h1><a class="btn" href="{{ route('site.biz.em.vacancy.new') }}">{{ __('site.emw_new') }}</a></div>
<p class="muted">{{ __('site.jb_no_fee') }}</p>
@forelse ($vacancies as $v)
  @php($counts = $v['applications'] ?? [])
  <a class="card bz-row" href="{{ route('site.biz.em.vacancy', $v['id']) }}" id="vac-{{ $v['id'] }}">
    <span><strong>{{ $v['title'] }}</strong><br><span class="muted">{{ $v['number'] }} · {{ $v['town'] }}, {{ $v['district']['name'] }}
      · {{ trans_choice('site.emw_apps_n', array_sum($counts), ['n' => array_sum($counts)]) }}@if (($counts['submitted'] ?? 0) > 0) · {{ __('site.emw_new_n', ['n' => $counts['submitted']]) }}@endif</span></span>
    <span class="pill {{ $v['status'] === 'published' ? 'ok' : '' }}">{{ __('site.emw_st_'.$v['status']) }}</span>
  </a>
@empty
  <div class="card" id="vacancies-empty"><p>{{ __('site.emw_none') }}</p></div>
@endforelse
@endsection
