@extends('site.layout')
@section('title', __('site.services'))
@section('content')
<h1>{{ __('site.services') }}</h1>
<p class="muted">{{ __('site.services_intro') }}</p>
@php
  // Matching picture for each family (same artwork as the app; IW-050r).
  $art = ['A' => 'buildings', 'B' => 'roofing', 'C' => 'gates', 'D' => 'welding', 'E' => 'cement', 'F' => 'quotes', 'G' => 'rental', 'H' => 'labour', 'I' => 'hardware', 'J' => 'property', 'K' => 'repairs'];
@endphp
<div class="families">
  @foreach ($families as $f)
    <section class="card" id="cat-{{ $f['code'] }}">
      <div class="fam-head"><span class="ill"><img src="/img/ill/{{ $art[substr($f['code'], 0, 1)] ?? 'more' }}.svg" alt="" width="48" height="48"></span><h2>{{ $f['title'] }}</h2></div>
      <ul>@foreach ($f['children'] as $c)<li><a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a></li>@endforeach</ul>
    </section>
  @endforeach
</div>
@endsection
