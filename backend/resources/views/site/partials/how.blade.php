{{-- How it works (IW-050z): three numbered steps on a dark band, joined by a line. --}}
<section class="how3" id="how" aria-labelledby="how-title">
  <div class="how3-head">
    <p class="kicker">{{ __('site.home_how_kicker') }}</p>
    <h2 id="how-title">{{ __('site.home_how_title') }}</h2>
  </div>
  <ol class="how3-steps">
    <li><span class="n">01</span><span class="i"><svg class="ic"><use href="#i-quote"/></svg></span><h3>{{ __('site.home_how_1') }}</h3><p>{{ __('site.home_how_1b') }}</p></li>
    <li><span class="n">02</span><span class="i"><svg class="ic"><use href="#i-chat"/></svg></span><h3>{{ __('site.home_how_2') }}</h3><p>{{ __('site.home_how_2b') }}</p></li>
    <li><span class="n">03</span><span class="i"><svg class="ic"><use href="#i-check"/></svg></span><h3>{{ __('site.home_how_3') }}</h3><p>{{ __('site.home_how_3b') }}</p></li>
  </ol>
  <a class="btn accent" href="{{ $siteUser ? route('site.requests.create') : route('site.sign-in') }}" id="home-post"><svg class="ic"><use href="#i-plus"/></svg>{{ __('site.mega_post') }}</a>
</section>

{{-- Why us (IW-050z): four promises as cards. --}}
<section class="why" aria-labelledby="why-title">
  <h2 id="why-title" class="why-title">{{ __('site.trust_title') }}</h2>
  <div class="why-grid">
    <div class="w"><span class="wi"><svg class="ic"><use href="#i-shield"/></svg></span><strong>{{ __('site.hp_checked') }}</strong><span>{{ __('site.hp_checked_b') }}</span></div>
    <div class="w"><span class="wi"><svg class="ic"><use href="#i-tag"/></svg></span><strong>{{ __('site.hp_prices') }}</strong><span>{{ __('site.hp_prices_b') }}</span></div>
    <div class="w"><span class="wi"><svg class="ic"><use href="#i-lock"/></svg></span><strong>{{ __('site.hp_private') }}</strong><span>{{ __('site.hp_private_b') }}</span></div>
    <div class="w"><span class="wi"><svg class="ic"><use href="#i-globe"/></svg></span><strong>{{ __('site.hp_lang') }}</strong><span>{{ __('site.hp_lang_b') }}</span></div>
  </div>
</section>
