{{-- Front page for visitors who are not signed in (IW-050x): a plain company website with "app icons" for what
     IRONWORKS.LK offers (owner's request, like ride-hailing sites). After sign-in the full marketplace home is shown. --}}
@php
  $apps = array_values(array_filter([
    ['services', 'i-services', route('site.services'), __('site.services'), __('site.home_t_services'), 'g0', true],
    ['providers', 'i-providers', route('site.providers'), __('site.nav_providers'), __('site.lp_providers_b'), 'g1', true],
    ['hardware', 'i-hardware', $siteMaterials ? route('site.materials.index') : null, __('site.materials'), __('site.home_t_hardware'), 'g2', $siteMaterials],
    ['rental', 'i-rental', $siteRentals ? route('site.rentals.index') : null, __('site.rentals'), __('site.home_t_rental'), 'g3', $siteRentals],
    ['labour', 'i-labour', $siteLabour ? route('site.labour.create') : null, __('site.lab_hire'), __('site.home_t_labour'), 'g4', $siteLabour],
    ['property', 'i-property', $siteProperty ? route('site.property.index') : null, __('site.pr_nav'), __('site.home_t_property'), 'g5', $siteProperty],
    ['jobs', 'i-jobs', $siteJobs ? route('site.jobs.index') : null, __('site.jb_nav'), __('site.home_t_jobs'), 'g6', $siteJobs],
    ['post', 'i-plus', route('site.sign-in'), __('site.mega_post'), __('site.lp_post_b'), 'g7', true],
  ], fn ($a) => $a[6]));
@endphp
<section class="lp-hero" aria-labelledby="hero-title">
  <div class="container lp-hero-in">
    <div>
      <span class="eyebrow">{{ __('site.home_eyebrow') }}</span>
      <h1 id="hero-title">{{ __('site.hero_title') }}</h1>
      <p class="lead">{{ __('site.hero_body') }}</p>
      {{-- IW-130: search first, so a visitor sees at once what the site is for and can start without signing in. --}}
      <form class="hero-search" method="get" action="{{ route('site.providers') }}" role="search">
        <div class="hs"><svg class="ic"><use href="#i-search"/></svg>
          <label for="lp-q" class="skip">{{ __('site.home_search_label') }}</label>
          <input id="lp-q" name="q" maxlength="100" placeholder="{{ __('site.home_search_ph') }}"></div>
        <div class="hs"><svg class="ic"><use href="#i-pin"/></svg>
          <label for="lp-d" class="skip">{{ __('site.district') }}</label>
          <select id="lp-d" name="district"><option value="">{{ __('site.home_all_island') }}</option>
            @foreach ($districts as $code => $d)<option value="{{ $code }}">{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
          </select></div>
        <button class="btn" type="submit">{{ __('site.home_search_btn') }}</button>
      </form>
      @if ($popular !== [])
        <p class="hero-pop"><span>{{ __('site.home_popular_short') }}</span>@foreach (array_slice($popular, 0, 4) as $c)<a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a>@endforeach</p>
      @endif
      <div class="lp-btns">
        <a class="btn accent" href="{{ route('site.sign-in') }}" id="lp-sign-in">{{ __('site.sign_in_cta') }}</a>
        <a class="btn ghost-w" href="#apps">{{ __('site.lp_see_all') }}</a>
      </div>
      <p class="hero-note"><span>{{ __('site.no_app_needed') }}</span></p>
    </div>
    {{-- A drawing of the app home (our own layout), not a screenshot. --}}
    <div class="phone" aria-hidden="true">
      <div class="ph-screen">
        <div class="ph-top"><b>IRONWORKS<i>.LK</i></b><span class="ph-bell"></span></div>
        <div class="ph-search"><svg class="ic"><use href="#i-search"/></svg><span>{{ __('site.home_search_ph') }}</span></div>
        <div class="ph-ad"><img src="/img/site/photos/welding.jpg" alt=""><span><em>{{ __('site.sponsored') }}</em><strong>{{ __('site.lp_ph_ad') }}</strong></span></div>
        <div class="ph-grid">
          @php
            $phIcons = array_map(fn ($a) => [$a[1], $a[3], $a[5]], $apps);
            foreach ($siteMega as $k => $f) { $phIcons[] = [\App\Support\SiteIcons::family($f['code']), $f['title'], 'g'.($k % 7)]; }
          @endphp
          @foreach (array_slice($phIcons, 0, 8) as [$icon, $label, $g])
            <span><i class="appic {{ $g }}"><svg class="ic"><use href="#{{ $icon }}"/></svg></i>{{ $label }}</span>
          @endforeach
        </div>
        <div class="ph-tiles"><img src="/img/site/photos/gates.jpg" alt=""><img src="/img/site/photos/roofing.jpg" alt=""></div>
        <div class="ph-nav"><span class="on"></span><span></span><span class="plus">+</span><span></span><span></span></div>
      </div>
    </div>
  </div>
</section>

<div class="container">
  <section class="section" id="apps" aria-labelledby="apps-title">
    <div class="section-head"><div><p class="kicker">{{ __('site.home_cats_kicker') }}</p><h2 id="apps-title">{{ __('site.lp_apps_title') }}</h2><p>{{ __('site.lp_apps_body') }}</p></div></div>
    <div class="apps">
      @foreach ($apps as [$id, $icon, $href, $label, $hint, $g])
        <a class="app" href="{{ $href }}" id="tile-{{ $id }}"><i class="appic lg {{ $g }}"><svg class="ic"><use href="#{{ $icon }}"/></svg></i><strong>{{ $label }}</strong><small>{{ $hint }}</small></a>
      @endforeach
    </div>
  </section>

  @include('site.partials.ad-rail')

  @include('site.partials.how')

  <section class="section split" id="sell" aria-labelledby="sell-title">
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
      <a class="btn" href="{{ route('site.sign-in') }}" id="home-start-selling">{{ __('site.ss_title') }} →</a>
    </div>
  </section>

  <section class="cta" aria-labelledby="cta-title">
    <div><h2 id="cta-title">{{ __('site.lp_cta_title') }}</h2><p>{{ __('site.lp_cta_body') }}</p>
      <div class="stores" id="get-app">
        <span class="store"><svg class="ic"><use href="#i-phone"/></svg><span><small>{{ __('site.lp_android_soon') }}</small><strong>{{ __('site.lp_android') }}</strong></span></span>
        <span class="store"><svg class="ic"><use href="#i-phone"/></svg><span><small>{{ __('site.lp_later') }}</small><strong>{{ __('site.lp_iphone') }}</strong></span></span>
      </div></div>
    <a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.sign_in_cta') }}</a>
  </section>
</div>
