{{-- Sponsored banner rail (IW-050v): live adverts only; our own notices (no "Sponsored" label) when none is live. --}}
  <section class="adrail" aria-label="{{ __('site.sponsored') }}" data-autoscroll>
    <div class="adrail-track">
      @forelse ($ads as $ad)
        @if ($ad['link_url'])<a class="adcard" href="{{ route('site.ad', $ad['campaign_id']) }}" rel="sponsored noopener">@else<div class="adcard">@endif
          <img src="{{ route('api.v1.ads.creative', ['campaignId' => $ad['campaign_id']], false) }}" alt="" width="{{ $ad['width'] }}" height="{{ $ad['height'] }}" loading="lazy">
          <span class="ad-body"><span class="sponsored">{{ __('site.sponsored') }}</span><strong>{{ $ad['headline'] }}</strong>@if ($ad['body'] !== '')<small>{{ $ad['body'] }}</small>@endif
            @if ($ad['link_url'])<em>{{ __('site.home_ad_view') }} →</em>@endif</span>
        @if ($ad['link_url'])</a>@else</div>@endif
      @empty
        {{-- No paid or approved adverts yet: our own two notices (not adverts, so no "Sponsored" label). --}}
        <a class="adcard house" href="{{ ($siteUser ? route('site.requests.create') : route('site.sign-in')) }}"><img src="/img/site/photos/welding.jpg" alt="" width="996" height="496" loading="lazy">
          <span class="ad-body"><strong>{{ __('site.home_house1_t') }}</strong><small>{{ __('site.home_house1_b') }}</small><em>{{ __('site.mega_post') }} →</em></span></a>
        <a class="adcard house" href="{{ $siteUser ? route('site.portal.start') : route('site.sign-in') }}"><img src="/img/site/photos/steel.jpg" alt="" width="996" height="496" loading="lazy">
          <span class="ad-body"><strong>{{ __('site.home_house2_t') }}</strong><small>{{ __('site.home_house2_b') }}</small><em>{{ __('site.ss_title') }} →</em></span></a>
      @endforelse
    </div>
    <div class="adrail-ctl" aria-hidden="true"><button type="button" class="ad-prev" tabindex="-1">‹</button><span class="ad-dots"></span><button type="button" class="ad-next" tabindex="-1">›</button></div>
  </section>
