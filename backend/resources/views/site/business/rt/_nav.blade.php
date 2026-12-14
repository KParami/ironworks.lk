{{-- My business → Machine hire sub-menu (IW-051d). --}}
<nav class="bz-nav" aria-label="{{ __('site.pt_role_TOOL_RENTAL_PROVIDER') }}">
  <a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a>
  <a href="{{ route('site.biz.rt.items') }}" @if (request()->routeIs('site.biz.rt.item*', 'site.biz.rt.unit*')) aria-current="page" @endif>{{ __('site.rt_items') }}</a>
  <a href="{{ route('site.biz.rt.bookings') }}" @if (request()->routeIs('site.biz.rt.booking*')) aria-current="page" @endif>{{ __('site.rt_bookings') }}</a>
</nav>
