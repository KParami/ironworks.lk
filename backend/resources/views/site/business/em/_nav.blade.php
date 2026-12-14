{{-- My business → Employer sub-menu (IW-051g). --}}
<nav class="bz-nav" aria-label="{{ __('site.pt_role_EMPLOYER') }}">
  <a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a>
  <a href="{{ route('site.biz.em.vacancies') }}" @if (request()->routeIs('site.biz.em.*')) aria-current="page" @endif>{{ __('site.emw_vacancies') }}</a>
</nav>
