@extends('site.layout')
@section('title', __('site.services'))
@section('content')
{{-- Services (IW-050v): the main families first; each shows its first services and opens to the full list. --}}
<div class="page-head"><p class="kicker">{{ __('site.home_cats_kicker') }}</p><h1>{{ __('site.services') }}</h1><p>{{ __('site.services_intro') }}</p></div>
<nav class="fam-jump" aria-label="{{ __('site.services') }}">
  @foreach ($families as $f)<a href="#cat-{{ $f['code'] }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg>{{ $f['title'] }}</a>@endforeach
</nav>
<div class="fam-grid">
  @foreach ($families as $f)
    @php
      $photo = \App\Support\SiteIcons::photo($f['code']);
    @endphp
    <section class="fam" id="cat-{{ $f['code'] }}">
      @if ($photo)<div class="fam-ph"><img src="/img/site/photos/{{ $photo }}.jpg" alt="" loading="lazy"></div>@endif
      <div class="fam-body">
        <div class="fam-head"><span class="ibox {{ \App\Support\SiteIcons::tint($f['code']) }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span>
          <div><h2>{{ $f['title'] }}</h2><small class="muted">{{ __('site.home_spec_n', ['n' => count($f['children'])]) }}</small></div></div>
        <ul>@foreach (array_slice($f['children'], 0, 6) as $c)<li><a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a></li>@endforeach</ul>
        @if (count($f['children']) > 6)
          <details class="fam-more"><summary>{{ __('site.mega_see_all', ['n' => count($f['children'])]) }}</summary>
            <ul>@foreach (array_slice($f['children'], 6) as $c)<li><a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a></li>@endforeach</ul>
          </details>
        @endif
      </div>
    </section>
  @endforeach
</div>
@endsection
