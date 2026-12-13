@extends('site.layout')
@section('title', __('site.ls_my'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.ls_my') }}</h1>
@if ($items === [])
  <p class="card">{{ __('site.ls_none') }}</p>
@else
  <div class="grid">
  @foreach ($items as $l)
    <article class="card">
      <h2><a href="{{ route('site.property.lease', $l['id']) }}">{{ $l['listing']['title'] }}</a></h2>
      <p class="muted">{{ $l['number'] }} · {{ $l['start_date'] }} → {{ $l['end_date'] }} · {{ $l['other_party'] }}</p>
      <p><strong>{{ __('site.ls_status_'.$l['status']) }}</strong></p>
    </article>
  @endforeach
  </div>
@endif
@endsection
