@extends('site.layout')
@section('title', __('site.services'))
@section('content')
<div class="page-head"><h1>{{ __('site.services') }}</h1><p>{{ __('site.services_intro') }}</p></div>
<div class="families">
  @foreach ($families as $f)
    <section class="card" id="cat-{{ $f['code'] }}">
      <div class="fam-head"><span class="ibox accent"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span><h2>{{ $f['title'] }}</h2></div>
      <ul>@foreach ($f['children'] as $c)<li><a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a></li>@endforeach</ul>
    </section>
  @endforeach
</div>
@endsection
