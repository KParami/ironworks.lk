@extends('site.layout')
@section('title', __('site.services'))
@section('content')
<h1>{{ __('site.services') }}</h1>
<p>{{ __('site.services_intro') }}</p>
<div class="families">
  @foreach ($families as $f)
    <section class="card" id="cat-{{ $f['code'] }}">
      <h2>{{ $f['title'] }}</h2>
      <ul>@foreach ($f['children'] as $c)<li><a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a></li>@endforeach</ul>
    </section>
  @endforeach
</div>
@endsection
