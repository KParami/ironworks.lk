@extends('site.layout')
@section('title', __('site.my_orders'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.my_orders') }}</h1>
<p><a href="{{ route('site.materials.index') }}">{{ __('site.materials') }}</a></p>
@if ($items === [])
  <p class="card">{{ __('site.no_orders_yet') }}</p>
@else
  <div class="grid">
  @foreach ($items as $o)
    <article class="card">
      <h2><a href="{{ route('site.materials.order', $o['id']) }}">{{ $o['product']['name'] }}</a></h2>
      <p class="muted">{{ $o['number'] }} · {{ $o['quantity'] }} {{ __('site.unit_'.$o['unit']) }}</p>
      <p><strong>{{ __('site.ostatus_'.$o['status']) }}</strong> · LKR {{ \App\Support\Money::format($o['total']) }}</p>
    </article>
  @endforeach
  </div>
@endif
@endsection
