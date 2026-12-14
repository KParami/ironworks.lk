@extends('site.layout')
@section('full', '1')
@section('content')
{{-- Home (IW-050s): a serious marketplace look — search first, clear sections, real catalogue only. --}}
<section class="hero" aria-labelledby="hero-title">
  <div class="container">
    <div>
      <span class="eyebrow">{{ __('site.home_eyebrow') }}</span>
      <h1 id="hero-title">{{ __('site.hero_title') }}</h1>
      <p class="lead">{{ __('site.hero_body') }}</p>
      <form class="hero-search" method="get" action="{{ route('site.providers') }}" role="search">
        <div class="hs"><svg class="ic"><use href="#i-search"/></svg>
          <label for="hero-q" class="skip">{{ __('site.home_search_label') }}</label>
          <input id="hero-q" name="q" maxlength="100" placeholder="{{ __('site.home_search_ph') }}"></div>
        <div class="hs"><svg class="ic"><use href="#i-pin"/></svg>
          <label for="hero-d" class="skip">{{ __('site.district') }}</label>
          <select id="hero-d" name="district"><option value="">{{ __('site.home_all_island') }}</option>
            @foreach ($districts as $code => $d)<option value="{{ $code }}">{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
          </select></div>
        <button class="btn" type="submit">{{ __('site.home_search_btn') }}</button>
      </form>
      <p class="hero-note">
        @if ($siteUser)<a href="{{ route('site.account') }}">{{ __('site.my_account') }}</a>@else<a href="{{ route('site.sign-in') }}">{{ __('site.sign_in_cta') }}</a>@endif
        <span>{{ __('site.no_app_needed') }}</span>
      </p>
    </div>
    <aside class="hero-panel" aria-label="{{ __('site.trust_title') }}">
      <div class="hp"><span class="ibox"><svg class="ic"><use href="#i-shield"/></svg></span><div><strong>{{ __('site.hp_checked') }}</strong><span>{{ __('site.hp_checked_b') }}</span></div></div>
      <div class="hp"><span class="ibox"><svg class="ic"><use href="#i-tag"/></svg></span><div><strong>{{ __('site.hp_prices') }}</strong><span>{{ __('site.hp_prices_b') }}</span></div></div>
      <div class="hp"><span class="ibox"><svg class="ic"><use href="#i-lock"/></svg></span><div><strong>{{ __('site.hp_private') }}</strong><span>{{ __('site.hp_private_b') }}</span></div></div>
      <div class="hp"><span class="ibox"><svg class="ic"><use href="#i-globe"/></svg></span><div><strong>{{ __('site.hp_lang') }}</strong><span>{{ __('site.hp_lang_b') }}</span></div></div>
    </aside>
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
<div class="container">
  <section class="section" aria-labelledby="cats-title">
    <div class="section-head"><div><p class="kicker">{{ __('site.home_cats_kicker') }}</p><h2 id="cats-title">{{ __('site.home_cats_title') }}</h2></div>
      <a href="{{ route('site.services') }}">{{ __('site.home_all_services') }} →</a></div>
    <div class="cats">
      @foreach ($tiles as [$icon, $href, $label, $hint])
        <a class="cat" href="{{ $href }}" id="tile-{{ $icon }}"><span class="ibox accent"><svg class="ic"><use href="#i-{{ $icon }}"/></svg></span>
          <span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span><svg class="ic go"><use href="#i-arrow"/></svg></a>
      @endforeach
    </div>
  </section>

  @if ($popular !== [])
  <section class="section" aria-labelledby="pop-title">
    <div class="section-head"><div><p class="kicker">{{ __('site.services') }}</p><h2 id="pop-title">{{ __('site.home_popular') }}</h2></div></div>
    <div class="chips">@foreach ($popular as $c)<a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a>@endforeach</div>
  </section>
  @endif

  @if ($ads !== [])
  <section class="section" aria-label="{{ __('site.sponsored') }}">
    <div class="grid">
    @foreach ($ads as $ad)
      <article class="card">
        @if ($ad['link_url'])<a class="ad" href="{{ route('site.ad', $ad['campaign_id']) }}" rel="sponsored noopener">@else<div class="ad">@endif
          <img src="{{ route('api.v1.ads.creative', ['campaignId' => $ad['campaign_id']], false) }}" alt="{{ $ad['headline'] }}" width="{{ $ad['width'] }}" height="{{ $ad['height'] }}" loading="lazy">
          <p><span class="sponsored">{{ __('site.sponsored') }}</span></p>
          <h2>{{ $ad['headline'] }}</h2>
          @if ($ad['body'] !== '')<p class="muted">{{ $ad['body'] }}</p>@endif
        @if ($ad['link_url'])</a>@else</div>@endif
      </article>
    @endforeach
    </div>
  </section>
  @endif

  <section class="section" aria-labelledby="how-title">
    <div class="section-head"><div><p class="kicker">{{ __('site.home_how_kicker') }}</p><h2 id="how-title">{{ __('site.home_how_title') }}</h2></div></div>
    <div class="steps">
      <div class="step"><span class="num">01</span><h3>{{ __('site.home_how_1') }}</h3><p>{{ __('site.home_how_1b') }}</p></div>
      <div class="step"><span class="num">02</span><h3>{{ __('site.home_how_2') }}</h3><p>{{ __('site.home_how_2b') }}</p></div>
      <div class="step"><span class="num">03</span><h3>{{ __('site.home_how_3') }}</h3><p>{{ __('site.home_how_3b') }}</p></div>
    </div>
  </section>

  <section class="section" aria-labelledby="sell-title">
    <div class="split">
      <div>
        <p class="kicker">{{ __('site.home_sell_kicker') }}</p>
        <h2 id="sell-title">{{ __('site.home_sell_title') }}</h2>
        <p>{{ __('site.home_sell_body') }}</p>
        <a class="btn" href="{{ $siteUser ? route('site.portal.start') : route('site.sign-in') }}" id="home-start-selling">{{ __('site.ss_title') }}</a>
      </div>
      <div class="side">
        <ul>
          <li><svg class="ic"><use href="#i-chat"/></svg>{{ __('site.home_sell_1') }}</li>
          <li><svg class="ic"><use href="#i-store"/></svg>{{ __('site.home_sell_2') }}</li>
          <li><svg class="ic"><use href="#i-invoice"/></svg>{{ __('site.home_sell_3') }}</li>
          <li><svg class="ic"><use href="#i-shield"/></svg>{{ __('site.home_sell_4') }}</li>
        </ul>
      </div>
    </div>
  </section>

  <section class="section trust" aria-label="{{ __('site.trust_title') }}">
    <div class="t"><span class="ibox"><svg class="ic"><use href="#i-providers"/></svg></span><div><strong>{{ __('site.find_title') }}</strong><span>{{ __('site.find_body') }}</span></div></div>
    <div class="t"><span class="ibox"><svg class="ic"><use href="#i-services"/></svg></span><div><strong>{{ __('site.offer_title') }}</strong><span>{{ __('site.offer_body') }}</span></div></div>
    <div class="t"><span class="ibox"><svg class="ic"><use href="#i-shield"/></svg></span><div><strong>{{ __('site.trust_title') }}</strong><span>{{ __('site.trust_body') }}</span></div></div>
    <div class="t"><span class="ibox"><svg class="ic"><use href="#i-globe"/></svg></span><div><strong>{{ __('site.hp_lang') }}</strong><span>{{ __('site.hp_lang_b') }}</span></div></div>
  </section>
</div>
@endsection
