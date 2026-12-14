{{-- My business → Warehouse rent / lease sub-menu (IW-051f). --}}
<nav class="bz-nav" aria-label="{{ __('site.pt_role_PROPERTY_PROVIDER') }}">
  <a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a>
  <a href="{{ route('site.biz.pr.listings') }}" @if (request()->routeIs('site.biz.pr.listing*')) aria-current="page" @endif>{{ __('site.prw_places') }}</a>
  <a href="{{ route('site.biz.pr.inquiries') }}" @if (request()->routeIs('site.biz.pr.inquir*')) aria-current="page" @endif>{{ __('site.prw_inquiries') }}</a>
  <a href="{{ route('site.biz.pr.leases') }}" @if (request()->routeIs('site.biz.pr.lease*')) aria-current="page" @endif>{{ __('site.prw_leases') }}</a>
</nav>
