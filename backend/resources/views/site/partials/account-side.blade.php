{{-- Side menu for the signed-in person's own pages (IW-050y): same on My account and every "my ..." page. --}}
@php
  $me = $siteUser->profile?->display_name;
  $sideLinks = array_values(array_filter([
    ['site.account', 'i-home', route('site.account'), __('site.dash_overview'), true],
    ['site.requests.*', 'i-quote', route('site.requests.index'), __('site.my_requests'), true],
    ['site.rentals.mine|site.rentals.booking', 'i-rental', $siteRentals ? route('site.rentals.mine') : null, __('site.my_rentals'), $siteRentals],
    ['site.materials.mine|site.materials.order', 'i-hardware', $siteMaterials ? route('site.materials.mine') : null, __('site.my_orders'), $siteMaterials],
    ['site.rfqs.*', 'i-list', $siteMaterials ? route('site.rfqs.index') : null, __('site.rfq_mine'), $siteMaterials],
    ['site.labour.mine|site.labour.show|site.labour.work|site.labour.create', 'i-labour', $siteLabour ? route('site.labour.mine') : null, __('site.lab_my'), $siteLabour],
    ['site.property.mine|site.property.inquiry', 'i-property', $siteProperty ? route('site.property.mine') : null, __('site.pr_my'), $siteProperty],
    ['site.property.saved', 'i-heart', $siteProperty ? route('site.property.saved') : null, __('site.pr_saved'), $siteProperty],
    ['site.property.leases|site.property.lease', 'i-key', $siteLease ? route('site.property.leases') : null, __('site.ls_my'), $siteLease],
    ['site.jobs.mine|site.jobs.application|site.jobs.profile', 'i-jobs', $siteJobs ? route('site.jobs.mine') : null, __('site.jb_my'), $siteJobs],
    ['site.safety.blocks', 'i-ban', $siteSafety ? route('site.safety.blocks') : null, __('site.sf_blocked_accounts'), $siteSafety],
  ], fn ($l) => $l[4]));
@endphp
<aside class="dash-side" aria-label="{{ __('site.my_account') }}">
  <div class="dash-me"><span class="av lg">{{ mb_strtoupper(mb_substr($me ?: 'U', 0, 1)) }}</span>
    <div><strong>{{ $me ?: __('site.my_account') }}</strong><small>{{ $siteUser->maskedPhone() }}</small></div></div>
  <nav class="dash-nav">
    @foreach ($sideLinks as [$match, $icon, $href, $label])
      <a href="{{ $href }}" @if (request()->routeIs(...explode('|', $match))) aria-current="page" @endif><svg class="ic"><use href="#{{ $icon }}"/></svg>{{ $label }}</a>
    @endforeach
    <a href="{{ route('site.account') }}#settings"><svg class="ic"><use href="#i-cog"/></svg>{{ __('site.dash_settings') }}</a>
  </nav>
  @if ($sitePortal ?? false)
    <a class="dash-biz" href="{{ route('site.portal.home') }}"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.pt_nav') }}</a>
  @else
    <a class="dash-biz" href="{{ route('site.portal.start') }}"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.ss_title') }}</a>
  @endif
</aside>
