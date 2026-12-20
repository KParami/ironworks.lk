@extends('site.layout')
@section('title', __('site.services'))
@section('content')
{{-- Services (IW-136, owner 2026-12-20: "service categories … තව වෙන විදිහට ලස්සනට පෙන්නන්න"):
     1) search first, 2) one picture card per type of work with its most asked-for services,
     3) a tidy A–Z style index with a menu of types beside it, 4) "can't find it? post a job". --}}
@php
  $popular = collect($families)->flatMap(fn ($f) => array_slice($f['children'], 0, 1))->take(6)->all();
  $pic = fn ($f, $i) => \App\Support\SiteIcons::photo($f['code']) ?? \App\Support\SiteIcons::sample('provider', $i, $f['code']);
@endphp
<section class="sv-hero" aria-labelledby="svc-title">
  <p class="kicker">{{ __('site.home_cats_kicker') }}</p>
  <h1 id="svc-title">{{ __('site.sv_title') }}</h1>
  <p class="sv-sub">{{ __('site.services_intro') }}</p>
  <form class="sv-search" method="get" action="{{ route('site.providers') }}" role="search">
    <svg class="ic"><use href="#i-search"/></svg>
    <label for="svc-q" class="skip">{{ __('site.home_search_label') }}</label>
    <input id="svc-q" name="q" maxlength="100" placeholder="{{ __('site.home_search_ph') }}">
    <button type="submit">{{ __('site.home_search_btn') }}</button>
  </form>
  @if ($popular !== [])
    <p class="sv-pop"><span>{{ __('site.home_popular_short') }}</span>@foreach ($popular as $c)<a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a>@endforeach</p>
  @endif
</section>

<section class="sv-types" aria-labelledby="sv-types-t">
  <div class="sv-head"><h2 id="sv-types-t">{{ __('site.sv_types') }}</h2><p>{{ __('site.sv_types_b', ['n' => collect($families)->sum(fn ($f) => count($f['children']))]) }}</p></div>
  <div class="sv-grid">
    @foreach ($families as $f)
      <article class="sv-card">
        <a class="sv-pic" href="{{ route('site.providers', ['category' => $f['code']]) }}" tabindex="-1" aria-hidden="true">
          <img src="/img/site/photos/{{ $pic($f, $loop->index) }}.jpg" alt="" loading="lazy" width="640" height="400">
          <span class="appic g{{ $loop->index % 7 }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span>
          <span class="sample">{{ __('site.sample_pic') }}</span>
        </a>
        <div class="sv-body">
          <h3><a href="{{ route('site.providers', ['category' => $f['code']]) }}">{{ $f['title'] }}</a></h3>
          <p class="sv-n">{{ __('site.home_spec_n', ['n' => count($f['children'])]) }}</p>
          <ul>@foreach (array_slice($f['children'], 0, 4) as $c)<li><a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a></li>@endforeach</ul>
          <a class="sv-all" href="#cat-{{ $f['code'] }}">{{ __('site.sv_see_all', ['n' => count($f['children'])]) }} →</a>
        </div>
      </article>
    @endforeach
  </div>
</section>

<section class="sv-index" aria-labelledby="sv-index-t">
  <div class="sv-head"><h2 id="sv-index-t">{{ __('site.sv_index') }}</h2></div>
  <div class="sv-dir">
    <nav class="sv-nav" aria-label="{{ __('site.sv_types') }}">
      @foreach ($families as $f)
        <a href="#cat-{{ $f['code'] }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg><span>{{ $f['title'] }}</span><small>{{ count($f['children']) }}</small></a>
      @endforeach
    </nav>
    <div class="sv-lists">
      @foreach ($families as $f)
        <section class="sv-list" id="cat-{{ $f['code'] }}" aria-labelledby="h-{{ $f['code'] }}">
          <header><span class="ibox {{ \App\Support\SiteIcons::tint($f['code']) }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span>
            <h3 id="h-{{ $f['code'] }}">{{ $f['title'] }}</h3>
            <a href="{{ route('site.providers', ['category' => $f['code']]) }}">{{ __('site.svc_find') }} →</a></header>
          <ul>
            @foreach ($f['children'] as $c)
              <li><a href="{{ route('site.providers', ['category' => $c['code']]) }}"><span>{{ $c['title'] }}</span><svg class="ic"><use href="#i-chev"/></svg></a></li>
            @endforeach
          </ul>
        </section>
      @endforeach
    </div>
  </div>
</section>

<section class="cta svc-cta" aria-labelledby="svc-cta">
  <div><h2 id="svc-cta">{{ __('site.svc_cta_t') }}</h2><p>{{ __('site.svc_cta_b') }}</p></div>
  <a class="btn" href="{{ $siteUser ? route('site.requests.create') : route('site.sign-in') }}">{{ __('site.mega_post') }}</a>
</section>
@endsection
