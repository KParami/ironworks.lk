{{-- Side menu for the signed-in person's own pages (IW-050y): same on My account and every "my ..." page. --}}
@php
  $me = $siteUser->profile?->display_name;
  $sideLinks = array_values(array_filter([
    ['site.account', 'i-home', route('site.account'), __('site.dash_overview'), true, ''],
    ['site.requests.*', 'i-quote', route('site.requests.index'), __('site.my_requests'), true, 'buy'],
    ['site.rentals.mine|site.rentals.booking', 'i-rental', $siteRentals ? route('site.rentals.mine') : null, __('site.my_rentals'), $siteRentals, 'buy'],
    ['site.materials.mine|site.materials.order', 'i-hardware', $siteMaterials ? route('site.materials.mine') : null, __('site.my_orders'), $siteMaterials, 'buy'],
    ['site.rfqs.*', 'i-list', $siteMaterials ? route('site.rfqs.index') : null, __('site.rfq_mine'), $siteMaterials, 'buy'],
    ['site.labour.mine|site.labour.show|site.labour.work|site.labour.create', 'i-labour', $siteLabour ? route('site.labour.mine') : null, __('site.lab_my'), $siteLabour, 'buy'],
    ['site.property.mine|site.property.inquiry', 'i-property', $siteProperty ? route('site.property.mine') : null, __('site.pr_my'), $siteProperty, 'places'],
    ['site.property.saved', 'i-heart', $siteProperty ? route('site.property.saved') : null, __('site.pr_saved'), $siteProperty, 'places'],
    ['site.property.leases|site.property.lease', 'i-key', $siteLease ? route('site.property.leases') : null, __('site.ls_my'), $siteLease, 'places'],
    ['site.jobs.mine|site.jobs.application|site.jobs.profile', 'i-jobs', $siteJobs ? route('site.jobs.mine') : null, __('site.jb_my'), $siteJobs, 'places'],
    ['site.safety.blocks', 'i-ban', $siteSafety ? route('site.safety.blocks') : null, __('site.sf_blocked_accounts'), $siteSafety, 'account'],
  ], fn ($l) => $l[4]));
  // IW-130: links are shown in small groups (buying / places and jobs / account) so the menu is easy to scan.
  $sideItems = [];
  $seen = '';
  foreach ($sideLinks as $l) {
      if ($l[5] !== $seen && $l[5] !== '') { $sideItems[] = ['head', $l[5]]; }
      $seen = $l[5];
      $sideItems[] = ['link', $l];
  }
  if ($seen !== 'account') { $sideItems[] = ['head', 'account']; }
@endphp
<aside class="dash-side" aria-label="{{ __('site.my_account') }}">
  <div class="dash-me"><span class="av lg">{{ mb_strtoupper(mb_substr($me ?: 'U', 0, 1)) }}</span>
    <div><strong>{{ $me ?: __('site.my_account') }}</strong><small>{{ $siteUser->maskedPhone() }}</small></div></div>
  <nav class="dash-nav">
    @foreach ($sideItems as [$kind, $item])
      @if ($kind === 'head')
        <p class="dash-group">{{ __('site.dash_g_'.$item) }}</p>
      @else
        <a href="{{ $item[2] }}" @if (request()->routeIs(...explode('|', $item[0]))) aria-current="page" @endif><svg class="ic"><use href="#{{ $item[1] }}"/></svg>{{ $item[3] }}</a>
      @endif
    @endforeach
    <a href="{{ route('site.account') }}#settings"><svg class="ic"><use href="#i-cog"/></svg>{{ __('site.dash_settings') }}</a>
  </nav>
  @if ($sitePortal ?? false)
    <a class="dash-biz" href="{{ route('site.portal.home') }}"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.pt_nav') }}</a>
  @else
    <a class="dash-biz" href="{{ route('site.portal.start') }}"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.ss_title') }}</a>
  @endif
</aside>
