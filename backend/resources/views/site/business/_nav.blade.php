{{-- My business → Services sub-menu (IW-051b). --}}
<nav class="bz-nav" aria-label="{{ __('site.pt_role_SERVICE_PROVIDER') }}">
  <a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a>
  <a href="{{ route('site.biz.requests') }}" @if (request()->routeIs('site.biz.request*')) aria-current="page" @endif>{{ __('site.bz_requests') }}</a>
  <a href="{{ route('site.biz.quotes') }}" @if (request()->routeIs('site.biz.quotes*')) aria-current="page" @endif>{{ __('site.bz_quotes') }}</a>
  <a href="{{ route('site.biz.profile') }}" @if (request()->routeIs('site.biz.profile*')) aria-current="page" @endif>{{ __('site.bz_profile') }}</a>
</nav>
