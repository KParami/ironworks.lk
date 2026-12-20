{{-- "Your advert here" slot on list pages (IW-142): our own notice, not an advert, so no "Sponsored" label. Selling this
     place as a paid list-page placement needs the owner's price decision first (ADD-141). --}}
<a class="adcard house adslot" href="{{ $siteUser ? route('site.portal.start') : route('site.sign-in') }}"><img src="/img/site/photos/{{ $slotPhoto ?? 'steel' }}.jpg" alt="" width="996" height="496" loading="lazy">
  <span class="ad-body"><span class="adslot-tag">IRONWORKS.LK</span><strong>{{ __('site.adslot_t') }}</strong><small>{{ __('site.adslot_b') }}</small><em>{{ __('site.adslot_cta') }} →</em></span></a>
