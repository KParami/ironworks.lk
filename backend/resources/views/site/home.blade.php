@extends('site.layout')
@section('full', '1')
@section('content')
{{-- Home (IW-050t, IW-050v): marketplace front page. Pictures in /img/site are sample placeholders (see README there). --}}
@php
  $post = $siteUser ? route('site.requests.create') : route('site.sign-in');
  $mods = array_filter([
    ['services', 'i-services', route('site.services'), __('site.services'), 't0', true],
    ['hardware', 'i-hardware', $siteMaterials ? route('site.materials.index') : null, __('site.materials'), 't3', $siteMaterials],
    ['rental', 'i-rental', $siteRentals ? route('site.rentals.index') : null, __('site.rentals'), 't1', $siteRentals],
    ['labour', 'i-labour', $siteLabour ? route('site.labour.create') : null, __('site.lab_hire'), 't2', $siteLabour],
    ['property', 'i-property', $siteProperty ? route('site.property.index') : null, __('site.pr_nav'), 't5', $siteProperty],
    ['jobs', 'i-jobs', $siteJobs ? route('site.jobs.index') : null, __('site.jb_nav'), 't4', $siteJobs],
  ], fn ($t) => $t[5]);
  $tiles = array_filter([
    ['services', 'services', route('site.services'), __('site.services'), __('site.home_t_services'), true],
    ['hardware', 'hardware', $siteMaterials ? route('site.materials.index') : null, __('site.materials'), __('site.home_t_hardware'), $siteMaterials],
    ['rental', 'machines', $siteRentals ? route('site.rentals.index') : null, __('site.rentals'), __('site.home_t_rental'), $siteRentals],
    ['labour', 'workers', $siteLabour ? route('site.labour.create') : null, __('site.lab_hire'), __('site.home_t_labour'), $siteLabour],
    ['property', 'warehouses', $siteProperty ? route('site.property.index') : null, __('site.pr_nav'), __('site.home_t_property'), $siteProperty],
    ['jobs', 'jobs', $siteJobs ? route('site.jobs.index') : null, __('site.jb_nav'), __('site.home_t_jobs'), $siteJobs],
  ], fn ($t) => $t[5]);
  $specialists = array_values(array_filter($siteMega, fn ($f) => \App\Support\SiteIcons::photo($f['code']) !== null));
@endphp

<section class="hero2" aria-labelledby="hero-title">
  <div class="container hero2-in">
    <div class="hero2-text">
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
      @if ($popular !== [])
        <p class="hero-pop"><span>{{ __('site.home_popular_short') }}</span>@foreach (array_slice($popular, 0, 5) as $c)<a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a>@endforeach</p>
      @endif
      <p class="hero-note">
        @if ($siteUser)<a href="{{ route('site.account') }}">{{ __('site.my_account') }}</a>@else<a href="{{ route('site.sign-in') }}">{{ __('site.sign_in_cta') }}</a>@endif
        <span>{{ __('site.no_app_needed') }}</span>
      </p>
    </div>
    <div class="mosaic" aria-hidden="true">
      <figure class="m1"><img src="/img/site/photos/welder.jpg" alt="" width="912" height="1096"></figure>
      <figure class="m2"><img src="/img/site/photos/gates.jpg" alt="" width="996" height="496"></figure>
      <figure class="m3"><img src="/img/site/photos/steel-tall.jpg" alt="" width="904" height="958"></figure>
      <span class="float f1"><svg class="ic"><use href="#i-shield"/></svg>{{ __('site.hp_checked') }}</span>
      <span class="float f2"><svg class="ic"><use href="#i-quote"/></svg>{{ __('site.home_free_quotes') }}</span>
    </div>
  </div>
</section>

<div class="container">
  <section class="cat-strip" aria-labelledby="strip-title">
    <h2 id="strip-title" class="skip">{{ __('site.home_cats_title') }}</h2>
    @foreach ($siteMega as $f)
      <a class="cs" href="{{ route('site.providers', ['category' => $f['code']]) }}" id="fam-{{ $f['code'] }}"><span class="ibox lg {{ \App\Support\SiteIcons::tint($f['code']) }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span><span>{{ $f['title'] }}</span></a>
    @endforeach
    <a class="cs" href="{{ route('site.services') }}"><span class="ibox lg t4"><svg class="ic"><use href="#i-grid"/></svg></span><span>{{ __('site.home_all_services') }}</span></a>
  </section>

  <section class="adrail" aria-label="{{ __('site.sponsored') }}">
    <div class="adrail-track">
      @forelse ($ads as $ad)
        @if ($ad['link_url'])<a class="adcard" href="{{ route('site.ad', $ad['campaign_id']) }}" rel="sponsored noopener">@else<div class="adcard">@endif
          <img src="{{ route('api.v1.ads.creative', ['campaignId' => $ad['campaign_id']], false) }}" alt="" width="{{ $ad['width'] }}" height="{{ $ad['height'] }}" loading="lazy">
          <span class="ad-body"><span class="sponsored">{{ __('site.sponsored') }}</span><strong>{{ $ad['headline'] }}</strong>@if ($ad['body'] !== '')<small>{{ $ad['body'] }}</small>@endif
            @if ($ad['link_url'])<em>{{ __('site.home_ad_view') }} →</em>@endif</span>
        @if ($ad['link_url'])</a>@else</div>@endif
      @empty
        {{-- No paid or approved adverts yet: our own two notices (not adverts, so no "Sponsored" label). --}}
        <a class="adcard house" href="{{ $post }}"><img src="/img/site/photos/welding.jpg" alt="" width="996" height="496" loading="lazy">
          <span class="ad-body"><strong>{{ __('site.home_house1_t') }}</strong><small>{{ __('site.home_house1_b') }}</small><em>{{ __('site.mega_post') }} →</em></span></a>
        <a class="adcard house" href="{{ $siteUser ? route('site.portal.start') : route('site.sign-in') }}"><img src="/img/site/photos/steel.jpg" alt="" width="996" height="496" loading="lazy">
          <span class="ad-body"><strong>{{ __('site.home_house2_t') }}</strong><small>{{ __('site.home_house2_b') }}</small><em>{{ __('site.ss_title') }} →</em></span></a>
      @endforelse
    </div>
  </section>

  @if ($specialists !== [])
  <section class="section" aria-labelledby="spec-title">
    <div class="section-head">
      <div><p class="kicker">{{ __('site.services') }}</p><h2 id="spec-title">{{ __('site.home_spec_title') }}</h2></div>
      <a href="{{ route('site.services') }}">{{ __('site.home_all_services') }} →</a>
    </div>
    <div class="spec-grid">
      @foreach (array_slice($specialists, 0, 4) as $i => $f)
        <a class="pcard{{ $i === 0 ? ' big' : '' }}" href="{{ route('site.providers', ['category' => $f['code']]) }}" id="spec-{{ $f['code'] }}">
          <img src="/img/site/photos/{{ \App\Support\SiteIcons::photo($f['code']) }}.jpg" alt="" loading="lazy">
          <span class="pc-body"><span><strong>{{ $f['title'] }}</strong><small>{{ __('site.home_spec_n', ['n' => $f['count']]) }}</small></span><span class="go"><svg class="ic"><use href="#i-arrow"/></svg></span></span>
        </a>
      @endforeach
      <a class="spec-all" href="{{ route('site.services') }}"><span class="ibox lg t0"><svg class="ic"><use href="#i-grid"/></svg></span>
        <strong>{{ __('site.home_all_services') }}</strong><small>{{ __('site.home_spec_all_b', ['n' => count($siteMega)]) }}</small><em>→</em></a>
    </div>
  </section>
  @endif

  <section class="section" aria-labelledby="cats-title">
    <div class="section-head">
      <div><p class="kicker">{{ __('site.home_cats_kicker') }}</p><h2 id="cats-title">{{ __('site.home_cats_title') }}</h2><p>{{ __('site.home_cats_body') }}</p></div>
      <a href="{{ route('site.providers') }}">{{ __('site.providers') }} →</a>
    </div>
    <div class="photo-cards">
      @foreach ($tiles as [$id, $img, $href, $label, $hint])
        <a class="pcard" href="{{ $href }}" id="tile-{{ $id }}">
          <img src="/img/site/{{ $img }}.jpg" alt="" width="960" height="640" loading="lazy">
          <span class="pc-body"><span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span><span class="go"><svg class="ic"><use href="#i-arrow"/></svg></span></span>
        </a>
      @endforeach
    </div>
  </section>

  <section class="section" aria-labelledby="how-title">
    <div class="how">
      <div class="how-head"><p class="kicker">{{ __('site.home_how_kicker') }}</p><h2 id="how-title">{{ __('site.home_how_title') }}</h2>
        <a class="btn accent" href="{{ $post }}" id="home-post"><svg class="ic"><use href="#i-plus"/></svg>{{ __('site.mega_post') }}</a></div>
      <div class="steps">
        <div class="step"><span class="snum"><svg class="ic"><use href="#i-quote"/></svg></span><h3>{{ __('site.home_how_1') }}</h3><p>{{ __('site.home_how_1b') }}</p></div>
        <div class="step"><span class="snum"><svg class="ic"><use href="#i-chat"/></svg></span><h3>{{ __('site.home_how_2') }}</h3><p>{{ __('site.home_how_2b') }}</p></div>
        <div class="step"><span class="snum"><svg class="ic"><use href="#i-check"/></svg></span><h3>{{ __('site.home_how_3') }}</h3><p>{{ __('site.home_how_3b') }}</p></div>
      </div>
    </div>
  </section>

  <div class="trust2" aria-label="{{ __('site.trust_title') }}">
    <div class="t"><span class="ibox t0"><svg class="ic"><use href="#i-shield"/></svg></span><div><strong>{{ __('site.hp_checked') }}</strong><span>{{ __('site.hp_checked_b') }}</span></div></div>
    <div class="t"><span class="ibox t3"><svg class="ic"><use href="#i-tag"/></svg></span><div><strong>{{ __('site.hp_prices') }}</strong><span>{{ __('site.hp_prices_b') }}</span></div></div>
    <div class="t"><span class="ibox t1"><svg class="ic"><use href="#i-lock"/></svg></span><div><strong>{{ __('site.hp_private') }}</strong><span>{{ __('site.hp_private_b') }}</span></div></div>
    <div class="t"><span class="ibox t2"><svg class="ic"><use href="#i-globe"/></svg></span><div><strong>{{ __('site.hp_lang') }}</strong><span>{{ __('site.hp_lang_b') }}</span></div></div>
  </div>

  <section class="section split" aria-labelledby="sell-title">
    <div class="ph"><img src="/img/site/workers.jpg" alt="" width="912" height="1096" loading="lazy">
      <span class="ph-badge"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.home_sell_badge') }}</span></div>
    <div>
      <p class="kicker">{{ __('site.home_sell_kicker') }}</p>
      <h2 id="sell-title">{{ __('site.home_sell_title') }}</h2>
      <p>{{ __('site.home_sell_body') }}</p>
      <ul>
        <li><svg class="ic"><use href="#i-chat"/></svg>{{ __('site.home_sell_1') }}</li>
        <li><svg class="ic"><use href="#i-store"/></svg>{{ __('site.home_sell_2') }}</li>
        <li><svg class="ic"><use href="#i-invoice"/></svg>{{ __('site.home_sell_3') }}</li>
        <li><svg class="ic"><use href="#i-shield"/></svg>{{ __('site.home_sell_4') }}</li>
      </ul>
      <a class="btn" href="{{ $siteUser ? route('site.portal.start') : route('site.sign-in') }}" id="home-start-selling">{{ __('site.ss_title') }} →</a>
    </div>
  </section>

  <section class="mods" aria-label="{{ __('site.nav_main') }}">
    @foreach ($mods as [$id, $icon, $href, $label, $tint])
      <a href="{{ $href }}" id="mod-{{ $id }}"><span class="ibox {{ $tint }}"><svg class="ic"><use href="#{{ $icon }}"/></svg></span>{{ $label }}<svg class="ic chev"><use href="#i-chev"/></svg></a>
    @endforeach
  </section>

  <section class="cta" aria-labelledby="cta-title">
    <div><h2 id="cta-title">{{ __('site.home_cta_title') }}</h2><p>{{ __('site.home_cta_body') }}</p></div>
    <a class="btn" href="{{ route('site.services') }}">{{ __('site.home_cta_btn') }}</a>
  </section>
</div>
@endsection
