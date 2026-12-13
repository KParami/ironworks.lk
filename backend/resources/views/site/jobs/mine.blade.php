@extends('site.layout')
@section('title', __('site.jb_my'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.jb_my') }}</h1>
@if ($items === [])
  <p class="card">{{ __('site.jb_no_applications') }} <a href="{{ route('site.jobs.index') }}">{{ __('site.jb_nav') }}</a></p>
@else
  <div class="grid">
  @foreach ($items as $a)
    <article class="card">
      <h2><a href="{{ route('site.jobs.application', $a['id']) }}">{{ $a['vacancy']['title'] }}</a></h2>
      <p class="muted">{{ $a['number'] }} · {{ $a['vacancy']['town'] }} · {{ $a['vacancy']['employer'] }}</p>
      <p><strong>{{ __('site.jb_st_'.$a['status']) }}</strong></p>
    </article>
  @endforeach
  </div>
@endif
@endsection
