@extends('site.layout')
@section('title', __('site.pr_compare'))
@section('content')
@php($M = \App\Support\Money::class)
@php($yes = fn ($b) => $b === null ? '—' : ($b ? __('site.yes') : __('site.no')))
@php($money = fn ($v) => $v === null ? __('site.pr_ask_owner') : 'LKR '.$M::format($v))
<p><a href="{{ route('site.property.index') }}">← {{ __('site.pr_nav') }}</a></p>
<h1>{{ __('site.pr_compare') }}</h1>
<div class="scroll-x">
<table id="compare-table">
  <thead><tr><th></th>@foreach ($items as $l)<th><a href="{{ route('site.property.show', $l['id']) }}">{{ $l['title'] }}</a></th>@endforeach</tr></thead>
  <tbody>
    <tr><th>{{ __('site.pr_type') }}</th>@foreach ($items as $l)<td>{{ $l['category']['title'] }}</td>@endforeach</tr>
    <tr><th>{{ __('site.district') }}</th>@foreach ($items as $l)<td>{{ $l['town'] }}, {{ $l['district']['name'] }}</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_purpose') }}</th>@foreach ($items as $l)<td>@if ($l['for_rent']){{ __('site.pr_rent') }}@endif @if ($l['for_lease']){{ __('site.pr_lease') }}@endif</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_price') }}</th>@foreach ($items as $l)<td>@if ($l['price']['rent'])LKR {{ $M::format($l['price']['rent']) }} / {{ __('site.pr_per_'.$l['price']['period']) }}@else{{ __('site.pr_per_negotiable') }}@endif</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_deposit') }}</th>@foreach ($items as $l)<td>{{ $money($l['price']['deposit']) }}</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_advance') }}</th>@foreach ($items as $l)<td>{{ $money($l['price']['advance']) }}</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_floor_area') }}</th>@foreach ($items as $l)<td>{{ $l['floor_area'] }} {{ $l['area_unit'] }}</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_three_phase') }}</th>@foreach ($items as $l)<td>{{ $yes($l['three_phase']) }}</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_truck') }}</th>@foreach ($items as $l)<td>{{ $yes($l['truck_access']) }}</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_available_from') }}</th>@foreach ($items as $l)<td>{{ $l['available_from'] }}</td>@endforeach</tr>
    <tr><th>{{ __('site.pr_owner') }}</th>@foreach ($items as $l)<td>{{ $l['owner']['name'] }}@if ($l['owner']['verification']) ✓@endif</td>@endforeach</tr>
  </tbody>
</table>
</div>
@endsection
