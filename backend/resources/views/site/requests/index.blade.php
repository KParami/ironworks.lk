@extends('site.layout')
@section('title', __('site.my_requests'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.my_requests') }}</h1>
<p><a class="btn" href="{{ route('site.requests.create') }}">{{ __('site.new_request') }}</a></p>
@if ($items === [])
  <p class="card">{{ __('site.no_requests') }}</p>
@else
  @foreach ($items as $r)
    <article class="card">
      <h2><a href="{{ route('site.requests.show', $r['id']) }}">{{ $r['title'] }}</a></h2>
      <p class="muted">{{ $r['number'] }} · {{ $r['category_title'] }} · {{ $r['district']['name'] }} · {{ __('site.rstatus_'.$r['status']) }} · {{ __('site.quotes_count', ['n' => $r['quote_count']]) }}</p>
    </article>
  @endforeach
@endif
@endsection
