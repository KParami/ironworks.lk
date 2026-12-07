@extends('site.layout')
@section('title', __('site.lab_my'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.lab_my') }}</h1>
<p>{{ __('site.lab_intro') }}</p>
@if ($canCreate)<p><a class="btn" href="{{ route('site.labour.create') }}">{{ __('site.lab_new') }}</a></p>@endif
@if ($items === [])
  <p class="card">{{ __('site.lab_none') }}</p>
@else
  <div class="grid">
  @foreach ($items as $r)
    <article class="card">
      <h2><a href="{{ route('site.labour.show', $r['id']) }}">{{ $r['title'] }}</a></h2>
      <p class="muted">{{ $r['number'] }} · {{ $r['start_date'] }} → {{ $r['end_date'] }} · {{ $r['district']['name'] }}</p>
      <p>@foreach ($r['positions'] as $p){{ $p['title'] }} × {{ $p['quantity'] }}@if (! $loop->last) · @endif @endforeach</p>
      <p><strong>{{ __('site.lab_status_'.$r['status']) }}</strong> · {{ trans_choice('site.lab_offer_count', $r['offer_count'], ['count' => $r['offer_count']]) }}</p>
    </article>
  @endforeach
  </div>
@endif
@endsection
