@extends('site.layout')
@section('title', __('site.rt_items'))
@section('noindex', '1')
@section('content')
@include('site.business.rt._nav')
<div class="pt-head"><h1>{{ __('site.rt_items') }}</h1><a class="btn" href="{{ route('site.biz.rt.item.new') }}">{{ __('site.rt_add_item') }}</a></div>
@forelse ($items as $i)
  <a class="card bz-row" href="{{ route('site.biz.rt.item', $i['id']) }}" id="item-{{ $i['id'] }}">
    <span><strong>{{ $i['title'] }}</strong><br><span class="muted">{{ $i['category']['title'] }} · LKR {{ \App\Support\Money::format($i['rates']['day']) }} {{ __('site.per_day') }}
      · {{ trans_choice('site.rt_units_n', count($i['units']), ['n' => count($i['units'])]) }}</span></span>
    <span class="bz-actions"><span class="pill {{ $i['published'] ? 'ok' : '' }}">{{ $i['published'] ? __('site.hw_published') : __('site.hw_draft') }}</span>
      @if ($i['hidden_reason'])<span class="pill">{{ __('site.hw_hidden') }}</span>@endif</span>
  </a>
@empty
  <div class="card" id="items-empty"><p>{{ __('site.rt_no_items') }}</p></div>
@endforelse
@endsection
