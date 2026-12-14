{{-- My business → Adverts and invoices sub-menu (IW-051h). --}}
<nav class="bz-nav" aria-label="{{ __('site.adw_invoices') }}">
  <a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a>
  <a href="{{ route('site.biz.ads') }}" @if (request()->routeIs('site.biz.ad*')) aria-current="page" @endif>{{ __('site.adw_ads') }}</a>
  <a href="{{ route('site.biz.billing') }}" @if (request()->routeIs('site.biz.billing*', 'site.biz.invoice*')) aria-current="page" @endif>{{ __('site.adw_invoices') }}</a>
</nav>
