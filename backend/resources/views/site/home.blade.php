@extends('site.layout')
@section('content')
{{-- Home (IW-050r, design canvas "WebHome"): search first, then the main categories with matching pictures. --}}
<section class="hero" aria-labelledby="hero-title">
  <div>
    <h1 id="hero-title">{{ __('site.hero_title') }}</h1>
    <p>{{ __('site.hero_body') }}</p>
    <form class="hero-search" method="get" action="{{ route('site.providers') }}" role="search">
      <label for="hero-q" class="skip">{{ __('site.home_search_label') }}</label>
      <input id="hero-q" name="q" maxlength="100" placeholder="{{ __('site.home_search_ph') }}">
      <button class="btn" type="submit">{{ __('site.home_search_btn') }}</button>
    </form>
    <div class="hero-actions">
      @if ($siteUser)
        <a class="btn ghost" href="{{ route('site.account') }}">{{ __('site.my_account') }}</a>
      @else
        <a class="btn ghost" href="{{ route('site.sign-in') }}">{{ __('site.sign_in_cta') }}</a>
      @endif
      <span class="muted">{{ __('site.no_app_needed') }}</span>
    </div>
  </div>
  <div class="hero-art" aria-hidden="true">
    @foreach (['gates', 'roofing', 'welding', 'hardware', 'rental', 'labour'] as $art)<span><img src="/img/ill/{{ $art }}.svg" alt="" width="48" height="48"></span>@endforeach
  </div>
</section>

@php
  $tiles = array_filter([
    ['services', route('site.services'), __('site.services'), __('site.home_t_services'), true],
    ['hardware', $siteMaterials ? route('site.materials.index') : null, __('site.materials'), __('site.home_t_hardware'), $siteMaterials],
    ['rental', $siteRentals ? route('site.rentals.index') : null, __('site.rentals'), __('site.home_t_rental'), $siteRentals],
    ['labour', $siteLabour ? route('site.labour.create') : null, __('site.lab_hire'), __('site.home_t_labour'), $siteLabour],
    ['property', $siteProperty ? route('site.property.index') : null, __('site.pr_nav'), __('site.home_t_property'), $siteProperty],
    ['jobs', $siteJobs ? route('site.jobs.index') : null, __('site.jb_nav'), __('site.home_t_jobs'), $siteJobs],
    ['providers', route('site.providers'), __('site.providers'), __('site.home_t_providers'), true],
  ], fn ($t) => $t[4]);
@endphp
<section aria-labelledby="cats-title">
  <div class="section-head"><h2 id="cats-title">{{ __('site.home_cats_title') }}</h2><a href="{{ route('site.services') }}">{{ __('site.home_all_services') }}</a></div>
  <div class="tiles">
    @foreach ($tiles as [$art, $href, $label, $hint])
      <a class="tile" href="{{ $href }}" id="tile-{{ $art }}"><span class="ill bg-{{ $art }}"><img src="/img/ill/{{ $art }}.svg" alt="" width="48" height="48"></span>{{ $label }}<small>{{ $hint }}</small></a>
    @endforeach
  </div>
</section>

@if ($ads !== [])
  <section aria-label="{{ __('site.sponsored') }}">
    <div class="section-head"><h2>{{ __('site.sponsored') }}</h2></div>
    <div class="grid">
    @foreach ($ads as $ad)
      <article class="card">
        @if ($ad['link_url'])<a class="ad" href="{{ route('site.ad', $ad['campaign_id']) }}" rel="sponsored noopener">@else<div class="ad">@endif
          <img src="{{ route('api.v1.ads.creative', ['campaignId' => $ad['campaign_id']], false) }}" alt="{{ $ad['headline'] }}" width="{{ $ad['width'] }}" height="{{ $ad['height'] }}" loading="lazy">
          <p><span class="sponsored">{{ __('site.sponsored') }}</span></p>
          <h2>{{ $ad['headline'] }}</h2>
          @if ($ad['body'] !== '')<p>{{ $ad['body'] }}</p>@endif
        @if ($ad['link_url'])</a>@else</div>@endif
      </article>
    @endforeach
    </div>
  </section>
@endif

<section aria-labelledby="how-title">
  <div class="section-head"><h2 id="how-title">{{ __('site.home_how_title') }}</h2></div>
  <div class="steps">
    <div class="card step"><h3>{{ __('site.home_how_1') }}</h3><p class="muted">{{ __('site.home_how_1b') }}</p></div>
    <div class="card step"><h3>{{ __('site.home_how_2') }}</h3><p class="muted">{{ __('site.home_how_2b') }}</p></div>
    <div class="card step"><h3>{{ __('site.home_how_3') }}</h3><p class="muted">{{ __('site.home_how_3b') }}</p></div>
  </div>
</section>

<section class="trust" aria-label="{{ __('site.trust_title') }}">
  <div class="card"><span class="ill bg-providers"><img src="/img/ill/providers.svg" alt="" width="48" height="48"></span><div><h2>{{ __('site.find_title') }}</h2><p class="muted">{{ __('site.find_body') }}</p></div></div>
  <div class="card"><span class="ill bg-services"><img src="/img/ill/tools.svg" alt="" width="48" height="48"></span><div><h2>{{ __('site.offer_title') }}</h2><p class="muted">{{ __('site.offer_body') }}</p></div></div>
  <div class="card"><span class="ill bg-quotes"><img src="/img/ill/quotes.svg" alt="" width="48" height="48"></span><div><h2>{{ __('site.trust_title') }}</h2><p class="muted">{{ __('site.trust_body') }}</p></div></div>
</section>

<section class="band" aria-labelledby="sell-title">
  <div><h2 id="sell-title">{{ __('site.home_sell_title') }}</h2><p class="muted">{{ __('site.home_sell_body') }}</p></div>
  <a class="btn secondary" href="{{ $siteUser ? route('site.portal.start') : route('site.sign-in') }}" id="home-start-selling">{{ __('site.ss_title') }}</a>
</section>
@endsection
