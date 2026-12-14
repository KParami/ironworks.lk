@extends('site.layout')
@section('title', __('site.hw_products'))
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
<div class="pt-head"><h1>{{ __('site.hw_products') }}</h1><a class="btn" href="{{ route('site.biz.hw.product.new') }}">{{ __('site.hw_add_product') }}</a></div>
@forelse ($products as $p)
  <a class="card bz-row" href="{{ route('site.biz.hw.product', $p['id']) }}" id="product-{{ $p['id'] }}">
    <span><strong>{{ $p['name'] }}</strong><br><span class="muted">{{ $p['category']['title'] }} ·
      @if ($p['pricing'] === 'fixed')LKR {{ \App\Support\Money::format($p['price']) }} / {{ __('site.unit_'.$p['unit']) }}@else{{ __('site.ask_for_price') }}@endif
      · {{ __('site.hw_stock') }}: {{ $p['stock'] }} {{ __('site.unit_'.$p['unit']) }}</span></span>
    <span class="bz-actions"><span class="pill {{ $p['published'] ? 'ok' : '' }}">{{ $p['published'] ? __('site.hw_published') : __('site.hw_draft') }}</span>
      @if (in_array($p['stock_status'], ['low', 'out'], true))<span class="pill">{{ __('site.stock_'.$p['stock_status']) }}</span>@endif
      @if ($p['hidden_reason'])<span class="pill">{{ __('site.hw_hidden') }}</span>@endif</span>
  </a>
@empty
  <div class="card" id="products-empty"><p>{{ __('site.hw_no_products') }}</p></div>
@endforelse
@endsection
