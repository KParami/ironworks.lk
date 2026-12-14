@extends('site.layout')
@section('title', __('site.my_account'))
@section('noindex', '1')
@section('content')
{{-- My account dashboard (IW-050v): side menu, welcome band, own counters, quick actions, settings. --}}
@php
  $name = $user->profile?->display_name;
  $cards = array_values(array_filter([
    ['requests', 'i-quote', route('site.requests.index'), __('site.my_requests'), 't0', true],
    ['rentals', 'i-rental', $siteRentals ? route('site.rentals.mine') : null, __('site.my_rentals'), 't1', $siteRentals],
    ['orders', 'i-hardware', $siteMaterials ? route('site.materials.mine') : null, __('site.my_orders'), 't3', $siteMaterials],
    ['rfqs', 'i-list', $siteMaterials ? route('site.rfqs.index') : null, __('site.rfq_mine'), 't2', $siteMaterials],
    ['labour', 'i-labour', $siteLabour ? route('site.labour.mine') : null, __('site.lab_my'), 't5', $siteLabour],
    ['places', 'i-property', $siteProperty ? route('site.property.mine') : null, __('site.pr_my'), 't4', $siteProperty],
    ['saved', 'i-heart', $siteProperty ? route('site.property.saved') : null, __('site.pr_saved'), 't5', $siteProperty],
    ['jobs', 'i-jobs', $siteJobs ? route('site.jobs.mine') : null, __('site.jb_my'), 't1', $siteJobs],
  ], fn ($c) => $c[5]));
  $actions = array_values(array_filter([
    ['i-plus', route('site.requests.create'), __('site.mega_post'), true],
    ['i-providers', route('site.providers'), __('site.nav_providers'), true],
    ['i-rental', $siteRentals ? route('site.rentals.index') : null, __('site.nav_rentals'), $siteRentals],
    ['i-hardware', $siteMaterials ? route('site.materials.index') : null, __('site.nav_materials'), $siteMaterials],
  ], fn ($a) => $a[3]));
@endphp
<div class="dash">
  <aside class="dash-side" aria-label="{{ __('site.my_account') }}">
    <div class="dash-me"><span class="av lg">{{ mb_strtoupper(mb_substr($name ?: 'U', 0, 1)) }}</span>
      <div><strong>{{ $name ?: __('site.my_account') }}</strong><small>{{ $user->maskedPhone() }}</small></div></div>
    <nav class="dash-nav">
      <a href="{{ route('site.account') }}" aria-current="page"><svg class="ic"><use href="#i-home"/></svg>{{ __('site.dash_overview') }}</a>
      @foreach ($cards as [$key, $icon, $href, $label])<a href="{{ $href }}"><svg class="ic"><use href="#{{ $icon }}"/></svg>{{ $label }}</a>@endforeach
      @if ($siteLease)<a href="{{ route('site.property.leases') }}"><svg class="ic"><use href="#i-key"/></svg>{{ __('site.ls_my') }}</a>@endif
      @if ($siteSafety)<a href="{{ route('site.safety.blocks') }}"><svg class="ic"><use href="#i-ban"/></svg>{{ __('site.sf_blocked_accounts') }}</a>@endif
      <a href="#settings"><svg class="ic"><use href="#i-cog"/></svg>{{ __('site.dash_settings') }}</a>
    </nav>
    @if ($sitePortal ?? false)
      <a class="dash-biz" href="{{ route('site.portal.home') }}"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.pt_nav') }}</a>
    @else
      <a class="dash-biz" href="{{ route('site.portal.start') }}"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.ss_title') }}</a>
    @endif
  </aside>

  <div class="dash-main">
    <section class="dash-hello">
      <div><p class="eyebrow">{{ __('site.dash_overview') }}</p>
        <h1>{{ $name ? __('site.hello', ['name' => $name]) : __('site.my_account') }}</h1>
        <p>{{ __('site.dash_hello_body') }}</p></div>
      <a class="btn accent" href="{{ route('site.requests.create') }}" id="dash-post"><svg class="ic"><use href="#i-plus"/></svg>{{ __('site.mega_post') }}</a>
    </section>
    @if ($user->status === \App\Domain\Identity\Models\User::STATUS_SUSPENDED)<p class="notice">{{ __('errors.account.suspended') }}</p>@endif
    @if ($user->status === \App\Domain\Identity\Models\User::STATUS_DELETION_PENDING)<p class="notice">{{ __('site.deletion_pending') }}</p>@endif

    <div class="dash-stats">
      @foreach ($cards as [$key, $icon, $href, $label, $tint])
        <a class="dstat" href="{{ $href }}" id="dstat-{{ $key }}"><span class="ibox {{ $tint }}"><svg class="ic"><use href="#{{ $icon }}"/></svg></span>
          <strong>{{ $stats[$key] ?? 0 }}</strong><span>{{ $label }}</span></a>
      @endforeach
    </div>

    <section class="dash-card">
      <h2>{{ __('site.dash_quick') }}</h2>
      <div class="dash-actions">
        @foreach ($actions as [$icon, $href, $label])<a href="{{ $href }}"><span class="ibox t4"><svg class="ic"><use href="#{{ $icon }}"/></svg></span>{{ $label }}<svg class="ic chev"><use href="#i-chev"/></svg></a>@endforeach
      </div>
    </section>

    <div class="dash-two" id="settings">
      <section class="dash-card">
        <h2>{{ __('site.dash_profile') }}</h2>
        <p class="muted">{{ __('site.phone') }}: <strong>{{ $user->maskedPhone() }}</strong></p>
        <form method="post" action="{{ route('site.account.update') }}">@csrf
          <label for="display_name">{{ __('site.your_name') }}</label>
          <input id="display_name" name="display_name" maxlength="80" value="{{ old('display_name', $user->profile?->display_name) }}">
          @error('display_name')<p class="error" role="alert">{{ $message }}</p>@enderror
          <label for="preferred_locale">{{ __('site.language') }}</label>
          <select id="preferred_locale" name="preferred_locale">
            @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $lname)
              <option value="{{ $code }}" @selected(old('preferred_locale', $user->preferred_locale) === $code)>{{ $lname }}</option>
            @endforeach
          </select>
          <p class="muted">{{ __('site.language_help') }}</p>
          <button class="btn" type="submit">{{ __('site.save') }}</button>
        </form>
      </section>
      <section class="dash-card" id="notify-channels">
        <h2>{{ __('site.notify_title') }}</h2>
        <form method="post" action="{{ route('site.account.email') }}">@csrf
          <label for="email">{{ __('site.email_label') }}</label>
          <input id="email" name="email" type="email" maxlength="190" value="{{ old('email', $user->email) }}">
          @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
          @if ($user->email)<p class="muted">✓ {{ __('site.email_is_verified') }}</p>@endif
          @if ($user->pending_email)<p class="notice">{{ __('site.email_pending', ['email' => $user->pending_email]) }}</p>@endif
          <p class="muted">{{ __('site.email_help') }}</p>
          <button class="btn secondary" type="submit">{{ __('site.save') }}</button>
        </form>
        <form method="post" action="{{ route('site.account.channels') }}">@csrf
          <label><input type="checkbox" name="sms" value="1" @checked($user->notify_sms)> {{ __('site.notify_by_sms') }}</label>
          <label><input type="checkbox" name="email" value="1" @checked($user->notify_email)> {{ __('site.notify_by_email') }}</label>
          <p class="muted">{{ __('site.notify_help') }}</p>
          <button class="btn secondary" type="submit">{{ __('site.save') }}</button>
        </form>
      </section>
    </div>

    <section class="dash-card">
      <h2>{{ __('site.profiles') }}</h2>
      <ul class="dash-profiles">
        @foreach ($actors as $a)
          <li><span class="av">{{ mb_strtoupper(mb_substr($a->organization?->displayName() ?? ($name ?: 'U'), 0, 1)) }}</span>{{ $a->organization?->displayName() ?? ($name ?: __('site.personal_profile')) }}</li>
        @endforeach
      </ul>
      <p class="muted">{{ __('site.more_coming') }}</p>
    </section>
  </div>
</div>
@endsection
