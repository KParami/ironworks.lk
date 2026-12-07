@extends('site.layout')
@section('title', __('site.my_rentals'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.my_rentals') }}</h1>
<p><a href="{{ route('site.rentals.index') }}">{{ __('site.rentals') }}</a></p>
@if ($items === [])
  <p class="card">{{ __('site.no_rentals_yet') }}</p>
@else
  <div class="grid">
  @foreach ($items as $b)
    <article class="card">
      <h2><a href="{{ route('site.rentals.booking', $b['id']) }}">{{ $b['item']['title'] }}</a></h2>
      <p class="muted">{{ $b['number'] }} · {{ $b['start_date'] }} → {{ $b['end_date'] }} · ×{{ $b['quantity'] }}</p>
      <p><strong>{{ __('site.bstatus_'.$b['status']) }}</strong> · LKR {{ \App\Support\Money::format($b['rental_amount']) }}</p>
    </article>
  @endforeach
  </div>
@endif
@endsection
