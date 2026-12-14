<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title') · {{ __('admin.console') }}</title>
<style nonce="{{ $cspNonce ?? '' }}">
  :root { --ink:#1b1f24; --muted:#5b6470; --line:#d7dce2; --brand:#1f4e79; --bg:#f4f6f8; --danger:#a1271b; --ok:#1f6f3f; }
  * { box-sizing: border-box; }
  body { margin:0; font: 16px/1.5 system-ui, "Noto Sans Sinhala", "Noto Sans Tamil", sans-serif; color:var(--ink); background:var(--bg); }
  header { background:var(--brand); color:#fff; padding:12px 20px; display:flex; gap:16px; align-items:center; justify-content:space-between; flex-wrap:wrap; }
  header a, header button { color:#fff; }
  .brand { font-weight:700; letter-spacing:.5px; }
  .langs a { margin-left:10px; }
  form.inline { display:inline; margin-left:10px; }
  .move form.inline { margin-left:4px; } .move button { padding:2px 9px; min-width:32px; } .move button:disabled { opacity:.35; cursor:default; }
  main { max-width:720px; margin:32px auto; padding:0 16px; }
  .card { background:#fff; border:1px solid var(--line); border-radius:10px; padding:24px; margin-bottom:16px; }
  h1 { font-size:1.4rem; margin:0 0 12px; }
  label { display:block; font-weight:600; margin:14px 0 6px; }
  input { width:100%; padding:12px; font-size:1rem; border:1px solid var(--line); border-radius:8px; }
  input:focus, button:focus, a:focus { outline:3px solid #f2b705; outline-offset:2px; }
  button.primary { margin-top:18px; min-height:48px; padding:0 22px; background:var(--brand); color:#fff; border:0; border-radius:8px; font-size:1rem; cursor:pointer; }
  button.link { background:none; border:0; text-decoration:underline; cursor:pointer; font:inherit; }
  .error { color:var(--danger); margin-top:8px; }
  .status { color:var(--ok); }
  .muted { color:var(--muted); }
  code.key { font-size:1.2rem; letter-spacing:2px; word-break:break-all; }
  nav.side { max-width:1100px; margin:16px auto 0; padding:0 16px; display:flex; gap:16px; flex-wrap:wrap; }
  nav.side a { padding:6px 10px; border-radius:6px; text-decoration:none; color:var(--brand); border:1px solid var(--line); background:#fff; }
  nav.side a[aria-current="page"] { background:var(--brand); color:#fff; }
  main.wide { max-width:1100px; }
  table { width:100%; border-collapse:collapse; background:#fff; }
  th, td { text-align:left; padding:8px; border-bottom:1px solid var(--line); vertical-align:top; }
  th { font-size:.9rem; color:var(--muted); }
  .pill { display:inline-block; padding:2px 8px; border-radius:999px; background:#e8eef5; font-size:.85rem; margin:2px; }
  .row { display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; }
  .row > * { flex:1 1 180px; }
  select, textarea { width:100%; padding:10px; font-size:1rem; border:1px solid var(--line); border-radius:8px; font-family:inherit; }
  .pager { margin-top:12px; }
  .prewrap { white-space:pre-wrap; overflow-wrap:anywhere; }
  label.inline-check { display:inline-flex; gap:6px; align-items:center; font-weight:400; margin:4px 14px 4px 0; }
  label.inline-check input { width:auto; }
  ul.codes { columns:2; font-family:ui-monospace, monospace; font-size:1.05rem; }
</style>
</head>
<body>
<header>
  <span class="brand">IRONWORKS.LK · {{ __('admin.console') }}</span>
  <span class="langs">
    <a href="?lang=en" lang="en">English</a><a href="?lang=si" lang="si">සිංහල</a><a href="?lang=ta" lang="ta">தமிழ்</a>
    @auth('staff')
      <form method="post" action="{{ route('admin.logout') }}" class="inline">
        @csrf <button class="link" type="submit">{{ __('admin.sign_out') }}</button>
      </form>
    @endauth
  </span>
</header>
@auth('staff')
  @php($me = auth('staff')->user())
  <nav class="side" aria-label="{{ __('admin.navigation') }}">
    <a href="{{ route('admin.dashboard') }}" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>{{ __('admin.nav.overview') }}</a>
    <a href="{{ route('admin.approvals.index') }}" @if (request()->routeIs('admin.approvals.*')) aria-current="page" @endif>{{ __('admin.nav.approvals') }}</a>
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::StaffView))
      <a href="{{ route('admin.staff.index') }}" @if (request()->routeIs('admin.staff.*')) aria-current="page" @endif>{{ __('admin.nav.staff') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ConfigView))
      <a href="{{ route('admin.settings.index') }}" @if (request()->routeIs('admin.settings.*')) aria-current="page" @endif>{{ __('admin.nav.settings') }}</a>
      <a href="{{ route('admin.notifications.index') }}" @if (request()->routeIs('admin.notifications.*')) aria-current="page" @endif>{{ __('admin.nav.notifications') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove))
      <a href="{{ route('admin.billing.index') }}" @if (request()->routeIs('admin.billing.*')) aria-current="page" @endif>{{ __('admin.nav.billing') }}</a>
      <a href="{{ route('admin.finance.index') }}" @if (request()->routeIs('admin.finance.*')) aria-current="page" @endif>{{ __('admin.nav.finance') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ModerationAct) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::SupportCases))
      <a href="{{ route('admin.requests.index') }}" @if (request()->routeIs('admin.requests.*')) aria-current="page" @endif>{{ __('admin.nav.requests') }}</a>
      <a href="{{ route('admin.reviews.index') }}" @if (request()->routeIs('admin.reviews.*')) aria-current="page" @endif>{{ __('admin.nav.reviews') }}</a>
      <a href="{{ route('admin.rentals.index') }}" @if (request()->routeIs('admin.rentals.*')) aria-current="page" @endif>{{ __('admin.nav.rentals') }}</a>
      <a href="{{ route('admin.materials.index') }}" @if (request()->routeIs('admin.materials.*')) aria-current="page" @endif>{{ __('admin.nav.materials') }}</a>
      <a href="{{ route('admin.labour.index') }}" @if (request()->routeIs('admin.labour.*')) aria-current="page" @endif>{{ __('admin.nav.labour') }}</a>
      <a href="{{ route('admin.property.index') }}" @if (request()->routeIs('admin.property.*')) aria-current="page" @endif>{{ __('admin.nav.property') }}</a>
      <a href="{{ route('admin.safety.index') }}" @if (request()->routeIs('admin.safety.*')) aria-current="page" @endif>{{ __('admin.nav.safety') }}</a>
      <a href="{{ route('admin.employment.index') }}" @if (request()->routeIs('admin.employment.*')) aria-current="page" @endif>{{ __('admin.nav.employment') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ModerationAct) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::VerificationReview) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::SupportCases))
      <a href="{{ route('admin.providers.index') }}" @if (request()->routeIs('admin.providers.*')) aria-current="page" @endif>{{ __('admin.nav.providers') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ContentPublish) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ContentDraft))
      <a href="{{ route('admin.categories.index') }}" @if (request()->routeIs('admin.categories.*')) aria-current="page" @endif>{{ __('admin.nav.categories') }}</a>
      <a href="{{ route('admin.content.legal') }}" @if (request()->routeIs('admin.content.legal*')) aria-current="page" @endif>{{ __('admin.nav.legal') }}</a>
      @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ContentPublish))
        <a href="{{ route('admin.content.help') }}" @if (request()->routeIs('admin.content.help*')) aria-current="page" @endif>{{ __('admin.nav.help') }}</a>
      @endif
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ContentPublish) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ModerationAct))
      <a href="{{ route('admin.ads.index') }}" @if (request()->routeIs('admin.ads.*')) aria-current="page" @endif>{{ __('admin.nav.ads') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::SupportCases))
      <a href="{{ route('admin.support.index') }}" @if (request()->routeIs('admin.support.*')) aria-current="page" @endif>{{ __('admin.nav.support') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::VerificationReview))
      <a href="{{ route('admin.verification.index') }}" @if (request()->routeIs('admin.verification.*')) aria-current="page" @endif>{{ __('admin.nav.verification') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::PrivacyManage))
      <a href="{{ route('admin.privacy.requests') }}" @if (request()->routeIs('admin.privacy.requests*')) aria-current="page" @endif>{{ __('admin.nav.privacy_requests') }}</a>
      <a href="{{ route('admin.privacy.holds') }}" @if (request()->routeIs('admin.privacy.holds*')) aria-current="page" @endif>{{ __('admin.nav.holds') }}</a>
    @endif
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::AuditView))
      <a href="{{ route('admin.audit.index') }}" @if (request()->routeIs('admin.audit.*')) aria-current="page" @endif>{{ __('admin.nav.audit') }}</a>
    @endif
    <a href="{{ route('admin.security') }}" @if (request()->routeIs('admin.security')) aria-current="page" @endif>{{ __('admin.my_security') }}</a>
  </nav>
@endauth
<main class="@yield('main_class')">
  @if (session('status'))<p class="status" role="status">{{ session('status') }}</p>@endif
  @error('action')<p class="error" role="alert">{{ $message }}</p>@enderror
  @yield('content')
</main>
</body>
</html>
