@extends('site.layout')
@section('title', __('site.services'))
@section('content')
{{-- Services directory (IW-050z): dark header with search and family shortcuts, then one row per family —
     a picture panel on the left, every service as a tap-friendly chip on the right. --}}
<section class="svc-hero" aria-labelledby="svc-title">
  <div>
    <p class="eyebrow">{{ __('site.home_cats_kicker') }}</p>
    <h1 id="svc-title">{{ __('site.services') }}</h1>
    <p>{{ __('site.services_intro') }}</p>
    <form class="svc-search" method="get" action="{{ route('site.providers') }}" role="search">
      <svg class="ic"><use href="#i-search"/></svg>
      <label for="svc-q" class="skip">{{ __('site.home_search_label') }}</label>
      <input id="svc-q" name="q" maxlength="100" placeholder="{{ __('site.home_search_ph') }}">
      <button type="submit">{{ __('site.home_search_btn') }}</button>
    </form>
  </div>
  <nav class="svc-jump" aria-label="{{ __('site.services') }}">
    @foreach ($families as $f)
      <a href="#cat-{{ $f['code'] }}"><span class="ibox {{ \App\Support\SiteIcons::tint($f['code']) }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span><span>{{ $f['title'] }}<small>{{ __('site.home_spec_n', ['n' => count($f['children'])]) }}</small></span></a>
    @endforeach
  </nav>
</section>

@foreach ($families as $f)
  @php
    $photo = \App\Support\SiteIcons::photo($f['code']);
  @endphp
  <section class="svc-fam" id="cat-{{ $f['code'] }}" aria-labelledby="h-{{ $f['code'] }}">
    <div class="svc-side{{ $photo ? '' : ' plain' }}">
      @if ($photo)<img src="/img/site/photos/{{ $photo }}.jpg" alt="" loading="lazy">@endif
      <div class="svc-side-in">
        <span class="appic g{{ $loop->index % 7 }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span>
        <h2 id="h-{{ $f['code'] }}">{{ $f['title'] }}</h2>
        <p>{{ __('site.home_spec_n', ['n' => count($f['children'])]) }}</p>
        <a class="btn" href="{{ route('site.providers', ['category' => $f['code']]) }}">{{ __('site.svc_find') }} →</a>
      </div>
    </div>
    <ul class="svc-chips">
      @foreach ($f['children'] as $c)
        <li><a href="{{ route('site.providers', ['category' => $c['code']]) }}"><span>{{ $c['title'] }}</span><svg class="ic"><use href="#i-chev"/></svg></a></li>
      @endforeach
    </ul>
  </section>
@endforeach

<section class="cta svc-cta" aria-labelledby="svc-cta">
  <div><h2 id="svc-cta">{{ __('site.svc_cta_t') }}</h2><p>{{ __('site.svc_cta_b') }}</p></div>
  <a class="btn" href="{{ $siteUser ? route('site.requests.create') : route('site.sign-in') }}">{{ __('site.mega_post') }}</a>
</section>
@endsection
