{{-- My business → Hardware sub-menu (IW-051c). --}}
<nav class="bz-nav" aria-label="{{ __('site.pt_role_MATERIAL_SUPPLIER') }}">
  <a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a>
  <a href="{{ route('site.biz.hw.products') }}" @if (request()->routeIs('site.biz.hw.product*')) aria-current="page" @endif>{{ __('site.hw_products') }}</a>
  <a href="{{ route('site.biz.hw.orders') }}" @if (request()->routeIs('site.biz.hw.order*')) aria-current="page" @endif>{{ __('site.hw_orders') }}</a>
  <a href="{{ route('site.biz.hw.boq') }}" @if (request()->routeIs('site.biz.hw.boq', 'site.biz.hw.boq.request')) aria-current="page" @endif>{{ __('site.hw_boq') }}</a>
  <a href="{{ route('site.biz.hw.boq.quotes') }}" @if (request()->routeIs('site.biz.hw.boq.quotes', 'site.biz.hw.boq.thread')) aria-current="page" @endif>{{ __('site.hw_boq_quotes') }}</a>
</nav>
