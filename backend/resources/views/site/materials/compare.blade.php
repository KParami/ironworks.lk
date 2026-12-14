@extends('site.layout')
@section('title', __('site.mc_compare'))
@section('content')
@php($M = \App\Support\Money::class)
@php($yes = fn ($b) => $b ? __('site.yes') : __('site.no'))
<p><a href="{{ route('site.materials.index') }}">← {{ __('site.materials') }}</a></p>
<h1>{{ __('site.mc_compare') }}</h1>
<p class="muted">{{ __('site.mc_note') }}</p>
<div class="scroll-x">
<table id="compare-table">
  <thead><tr><th></th>@foreach ($items as $p)<th><a href="{{ route('site.materials.show', $p['id']) }}">{{ $p['name'] }}</a></th>@endforeach</tr></thead>
  <tbody>
    <tr><th>{{ __('site.material_type') }}</th>@foreach ($items as $p)<td>{{ $p['category']['title'] }}</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_brand') }}</th>@foreach ($items as $p)<td>{{ $p['brand'] ?? '—' }}</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_price') }}</th>@foreach ($items as $p)<td>@if ($p['pricing'] === 'fixed')LKR {{ $M::format($p['price']) }} / {{ __('site.unit_'.$p['unit']) }}@else{{ __('site.ask_for_price') }}@endif</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_min_order') }}</th>@foreach ($items as $p)<td>{{ $p['min_order'] }} {{ __('site.unit_'.$p['unit']) }}</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_stock') }}</th>@foreach ($items as $p)<td>{{ __('site.stock_'.$p['stock_status']) }}</td>@endforeach</tr>
    <tr><th>{{ __('site.district') }}</th>@foreach ($items as $p)<td>{{ $p['district']['name'] }}@if ($p['area']), {{ $p['area'] }}@endif</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_collect') }}</th>@foreach ($items as $p)<td>{{ $yes($p['collect']) }}</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_delivery') }}</th>@foreach ($items as $p)<td>@if ($p['delivery_fee'] !== null)LKR {{ $M::format($p['delivery_fee']) }}@else{{ __('site.no') }}@endif @if ($p['delivery_note'])<br><span class="muted">{{ $p['delivery_note'] }}</span>@endif</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_supplier') }}</th>@foreach ($items as $p)<td>{{ $p['supplier']['name'] }}@if ($p['supplier']['verification']) · <span class="sponsored">✓ {{ __('site.checked_by_team') }}</span>@endif</td>@endforeach</tr>
    <tr><th>{{ __('site.mc_completed') }}</th>@foreach ($items as $p)<td>{{ $p['supplier']['completed_orders'] }}</td>@endforeach</tr>
  </tbody>
</table>
</div>
@endsection
