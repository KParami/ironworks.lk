{{-- My business → Labour supply sub-menu (IW-051e). --}}
<nav class="bz-nav" aria-label="{{ __('site.pt_role_LABOUR_PROVIDER') }}">
  <a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a>
  <a href="{{ route('site.biz.lb.feed') }}" @if (request()->routeIs('site.biz.lb.feed', 'site.biz.lb.request')) aria-current="page" @endif>{{ __('site.lw_feed') }}</a>
  <a href="{{ route('site.biz.lb.offers') }}" @if (request()->routeIs('site.biz.lb.offers', 'site.biz.lb.work')) aria-current="page" @endif>{{ __('site.lw_offers') }}</a>
  <a href="{{ route('site.biz.lb.workers') }}" @if (request()->routeIs('site.biz.lb.worker*')) aria-current="page" @endif>{{ __('site.lw_workers') }}</a>
</nav>
