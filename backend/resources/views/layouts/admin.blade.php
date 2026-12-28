<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" type="image/png" sizes="64x64" href="/img/brand/favicon-64.png">
<title>@yield('title') · {{ __('admin.console') }}</title>
<style nonce="{{ $cspNonce ?? '' }}">
  /* Admin console (IW-050s; IW-050u: black, white and orange like the logo and the website). */
  @font-face { font-family:"Inter"; src:url("/fonts/Inter-Regular.woff") format("woff"); font-weight:400; font-display:swap; }
  @font-face { font-family:"Inter"; src:url("/fonts/Inter-Medium.woff") format("woff"); font-weight:500; font-display:swap; }
  @font-face { font-family:"Inter"; src:url("/fonts/Inter-SemiBold.woff") format("woff"); font-weight:600; font-display:swap; }
  @font-face { font-family:"Inter Display"; src:url("/fonts/InterDisplay-ExtraBold.woff") format("woff"); font-weight:800; font-display:swap; }
  @font-face { font-family:"Anton"; src:url("/fonts/Anton-Regular.woff") format("woff"); font-weight:400; font-display:swap; }
  :root { --ink:#111111; --muted:#5F6368; --line:#E8E8E6; --brand:#111111; --accent:#C2410C; --orange:#EA580C; --bg:#F6F6F4; --soft:#F1F1EF; --danger:#B42318; --ok:#067647; }
  h1, .kpi strong { font-family:"Inter Display", "Inter", sans-serif; }
  .sb-brand .wm { font-family:"Anton", "Arial Narrow", Impact, sans-serif; font-size:1.35rem; font-weight:400; letter-spacing:.5px; line-height:1; }
  .sb-brand .wm i { color:var(--orange); font-style:normal; }
  * { box-sizing: border-box; }
  body { margin:0; font: 15px/1.55 Inter, "Segoe UI", system-ui, "Noto Sans Sinhala", "Iskoola Pota", "Noto Sans Tamil", "Nirmala UI", sans-serif; color:var(--ink); background:var(--bg); -webkit-font-smoothing:antialiased; }
  a { color:var(--accent); }
  .shell { display:grid; grid-template-columns:250px 1fr; min-height:100vh; }
  .sidebar { background:#0B0B0C; color:#9AA0A6; padding:18px 12px 28px; position:sticky; top:0; height:100vh; overflow-y:auto; }
  .sb-brand { display:flex; gap:10px; align-items:center; color:#fff; font-weight:800; padding:4px 8px 14px; text-decoration:none; }
  .sb-brand b { width:34px; height:34px; border-radius:9px; background:var(--orange); display:inline-flex; align-items:center; justify-content:center; font-size:.8rem; color:#fff; flex-shrink:0; }
  .sb-brand small { display:block; font-weight:500; color:#80868B; font-size:.75rem; margin-top:4px; }
  .sb-group { margin-top:14px; }
  .sb-group h2 { font-size:.68rem; letter-spacing:1.1px; text-transform:uppercase; color:#6B7A90; margin:0 0 4px 10px; font-weight:700; }
  .sidebar a.sb { display:flex; align-items:center; gap:10px; color:#C7CFDB; text-decoration:none; padding:7px 10px; border-radius:8px; font-size:.9rem; font-weight:500; }
  .sidebar a.sb:hover { background:rgba(255,255,255,.06); color:#fff; }
  .sidebar a.sb[aria-current="page"] { background:rgba(234,88,12,.18); color:#fff; box-shadow:inset 3px 0 0 var(--orange); }
  .sidebar a.sb::before { content:""; width:5px; height:5px; border-radius:3px; background:currentColor; opacity:.5; }
  .topbar { background:#fff; border-bottom:1px solid var(--line); display:flex; align-items:center; gap:16px; justify-content:space-between; padding:0 28px; min-height:60px; position:sticky; top:0; z-index:5; }
  .topbar .crumb { font-weight:700; font-size:1rem; }
  .topbar .right { display:flex; gap:14px; align-items:center; }
  .lang-menu { position:relative; display:inline-block; } .lang-menu summary { list-style:none; cursor:pointer; font-size:.82rem; font-weight:700; padding:6px 12px; border-radius:8px; background:var(--soft); color:var(--ink); } .lang-menu summary::-webkit-details-marker { display:none; }
  .lang-list { position:absolute; right:0; top:calc(100% + 6px); z-index:50; background:#fff; border:1px solid var(--line); border-radius:12px; padding:6px; min-width:140px; display:flex; flex-direction:column; box-shadow:0 14px 30px -14px rgba(0,0,0,.35); } .lang-list a { padding:8px 10px; border-radius:8px; text-decoration:none; color:var(--ink); font-size:.88rem; } .lang-list a:hover { background:var(--soft); } .lang-list a[aria-current="true"] { font-weight:700; color:var(--accent); }
  .guest .lang-menu { margin-top:18px; }
  .langs { display:inline-flex; gap:2px; background:var(--soft); border-radius:8px; padding:3px; }
  .langs a { text-decoration:none; color:var(--ink); font-size:.8rem; font-weight:600; padding:3px 8px; border-radius:6px; }
  .who { display:flex; gap:8px; align-items:center; font-weight:600; font-size:.9rem; }
  .who i { width:30px; height:30px; border-radius:15px; background:var(--brand); color:#fff; font-style:normal; display:inline-flex; align-items:center; justify-content:center; font-size:.8rem; }
  .content { padding:28px; min-width:0; }
  main { max-width:760px; }
  main.wide { max-width:1240px; }
  .guest { min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:24px; background:radial-gradient(800px 400px at 80% -10%, rgba(234,88,12,.28), transparent 60%), #0B0B0C; }
  .guest .sb-brand { font-size:1.15rem; padding-bottom:20px; }
  .guest main { width:100%; max-width:440px; margin:0; }
  .guest .langs { background:rgba(255,255,255,.08); margin-top:18px; } .guest .langs a { color:#C7CFDB; }
  .card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:24px; margin-bottom:16px; box-shadow:0 1px 2px rgba(15,23,42,.04); }
  h1 { font-size:1.5rem; margin:0 0 14px; letter-spacing:-.4px; font-weight:800; }
  label { display:block; font-weight:600; margin:14px 0 6px; font-size:.9rem; }
  input, select, textarea { width:100%; padding:10px 12px; font-size:.97rem; border:1px solid #CBD5E1; border-radius:9px; font-family:inherit; background:#fff; color:var(--ink); }
  input:focus, select:focus, textarea:focus { outline:none; border-color:var(--brand); box-shadow:0 0 0 3px rgba(17,17,17,.08); }
  button:focus-visible, a:focus-visible { outline:3px solid #F2B705; outline-offset:2px; }
  input[type=checkbox], input[type=radio] { width:auto; accent-color:var(--accent); }
  button { font-family:inherit; }
  main button:not(.link):not(.iw-btn) { min-height:38px; padding:0 14px; background:var(--brand); color:#fff; border:0; border-radius:8px; font-weight:600; font-size:.92rem; cursor:pointer; }
  main button:not(.link):not(.iw-btn):hover { filter:brightness(1.15); }
  main button:disabled { opacity:.45; cursor:default; }
  button.primary { margin-top:18px; min-height:44px; padding:0 20px; background:var(--accent); color:#fff; border:0; border-radius:9px; font-size:.95rem; font-weight:700; cursor:pointer; }
  button.primary:hover { filter:brightness(.94); }
  button.link { background:none; border:0; text-decoration:underline; cursor:pointer; font:inherit; color:var(--accent); padding:0; }
  .error { color:var(--danger); margin-top:8px; }
  .status { color:var(--ok); background:#ECFDF3; border:1px solid #ABEFC6; border-radius:10px; padding:10px 14px; }
  .status.iw-flash-done { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); }
  .muted { color:var(--muted); }
  code.key { font-size:1.2rem; letter-spacing:2px; word-break:break-all; }
  form.inline { display:inline; margin-left:10px; }
  .move form.inline { margin-left:4px; } .move { white-space:nowrap; } main .move button:not(.link):not(.iw-btn) { padding:2px 9px; min-width:32px; min-height:30px; background:var(--soft); color:var(--ink); border:1px solid var(--line); } .move button:disabled { opacity:.35; cursor:default; }
  table { width:100%; border-collapse:separate; border-spacing:0; background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; }
  th, td { text-align:left; padding:10px 12px; border-bottom:1px solid var(--line); vertical-align:top; }
  tr:last-child td { border-bottom:0; }
  th { font-size:.74rem; color:var(--muted); text-transform:uppercase; letter-spacing:.6px; background:#F8FAFC; font-weight:700; }
  tbody tr:hover td { background:#FAFBFC; }
  .card table { border:0; border-radius:0; }
  .pill { display:inline-block; padding:2px 9px; border-radius:999px; background:#EEF2F7; font-size:.8rem; font-weight:600; margin:2px; }
  .row { display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; }
  .row > * { flex:1 1 180px; }
  .pager { margin-top:12px; }
  .prewrap { white-space:pre-wrap; overflow-wrap:anywhere; }
  label.inline-check { display:inline-flex; gap:6px; align-items:center; font-weight:400; margin:4px 14px 4px 0; }
  label.inline-check input { width:auto; }
  ul.codes { columns:2; font-family:ui-monospace, monospace; font-size:1.05rem; }
  /* Dashboard */
  .kpis { display:grid; grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); gap:14px; margin-bottom:18px; }
  .kpi { background:#fff; border:1px solid var(--line); border-radius:14px; padding:18px; text-decoration:none; color:var(--ink); display:block; }
  a.kpi:hover { border-color:#CBD5E1; box-shadow:0 10px 24px -14px rgba(15,23,42,.3); }
  .kpi span { display:block; color:var(--muted); font-size:.84rem; font-weight:600; }
  .kpi strong { display:block; font-size:2rem; letter-spacing:-1px; margin-top:4px; }
  .kpi.hot strong { color:var(--accent); }
  .dash { display:grid; grid-template-columns:2fr 1fr; gap:16px; }
  .chart { display:flex; align-items:flex-end; gap:8px; height:190px; padding-top:10px; }
  .chart .bar { flex:1; min-width:0; display:flex; flex-direction:column; align-items:center; justify-content:flex-end; gap:6px; height:100%; }
  .chart .bar i { display:block; width:100%; max-width:28px; border-radius:6px 6px 2px 2px; background:linear-gradient(180deg, #F97316, #C2410C); min-height:3px; }
  .chart i.h0 { height:2%; } .chart i.h5 { height:5%; } .chart i.h10 { height:10%; } .chart i.h15 { height:15%; } .chart i.h20 { height:20%; } .chart i.h25 { height:25%; } .chart i.h30 { height:30%; } .chart i.h35 { height:35%; } .chart i.h40 { height:40%; } .chart i.h45 { height:45%; } .chart i.h50 { height:50%; } .chart i.h55 { height:55%; } .chart i.h60 { height:60%; } .chart i.h65 { height:65%; } .chart i.h70 { height:70%; } .chart i.h75 { height:75%; }
  .chart .bar b { font-size:.75rem; }
  .chart .bar small { font-size:.66rem; color:var(--muted); white-space:nowrap; }
  .shell > * { min-width:0; } /* IW-133: wide tables scroll inside their box instead of widening the page */
  .row-between { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; } .row-between h1 { margin:0; }
  a.btn-primary { display:inline-flex; align-items:center; padding:10px 18px; border-radius:10px; background:var(--ink); color:#fff; text-decoration:none; font-weight:600; }
  .role-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:10px; margin:8px 0 16px; }
  .role-card { display:flex; gap:10px; align-items:flex-start; border:1px solid var(--line); border-radius:12px; padding:12px 14px; cursor:pointer; background:#fff; }
  .role-card:has(input:checked) { border-color:var(--accent); box-shadow:0 0 0 1px var(--accent); } .role-card.locked { opacity:.6; cursor:not-allowed; }
  .role-card input { margin-top:3px; } .rc-body { display:flex; flex-direction:column; gap:4px; } .rc-body small { color:var(--muted); }
  .rc-perms { display:flex; flex-wrap:wrap; gap:4px; } .rc-perms i { font-style:normal; font-size:.74rem; background:var(--soft); border-radius:6px; padding:2px 7px; } .rc-body em { font-size:.78rem; color:var(--accent); }
  .invite-once { border-color:var(--accent); } .invite-once code { word-break:break-all; }
  .sb-toggle, .sb-btn { display:none; }
  @media (max-width: 1000px) { .sb-btn { display:inline-flex; align-items:center; margin:10px 0 0 4px; padding:8px 16px; border-radius:999px; border:1px solid rgba(255,255,255,.25); color:#fff; font-weight:600; font-size:.9rem; cursor:pointer; }
    .sidebar nav.side { display:none; } .sb-toggle:checked ~ nav.side { display:block; } .sidebar { padding-bottom:16px; }
    table { display:block; overflow-x:auto; white-space:nowrap; } .kpis { grid-template-columns:1fr 1fr; } .chart { gap:3px; } .chart .bar small { font-size:.55rem; white-space:nowrap; writing-mode:vertical-rl; transform:rotate(180deg); } .dash > * { min-width:0; } }
  @media (max-width: 1000px) { .shell { grid-template-columns:1fr; } .sidebar { position:static; height:auto; } .dash { grid-template-columns:1fr; } .content { padding:18px; } .topbar { padding:0 18px; } }
  /* Popups (public/js/iw-ui.js) */
  .iw-backdrop { position:fixed; inset:0; z-index:50; background:rgba(15,23,42,.55); display:flex; align-items:center; justify-content:center; padding:20px; opacity:0; transition:opacity .16s; }
  .iw-backdrop.iw-show { opacity:1; }
  .iw-dialog { width:100%; max-width:430px; background:#fff; border-radius:18px; padding:30px 28px 22px; text-align:center; box-shadow:0 30px 70px -20px rgba(0,0,0,.45); transform:scale(.94); transition:transform .16s; }
  .iw-show .iw-dialog { transform:scale(1); }
  .iw-icon svg { width:66px; height:66px; fill:none; stroke-width:3; stroke-linecap:round; stroke-linejoin:round; }
  .iw-success .iw-icon svg { stroke:#12B76A; } .iw-error .iw-icon svg { stroke:#F04438; } .iw-warning .iw-icon svg { stroke:#F79009; } .iw-info .iw-icon svg { stroke:#2E90FA; }
  .iw-icon svg circle:first-child { stroke-opacity:.25; }
  .iw-title { font-size:1.3rem; margin:12px 0 6px; }
  .iw-text { color:var(--muted); margin:0; white-space:pre-line; }
  .iw-actions { display:flex; gap:10px; justify-content:center; margin-top:22px; }
  .iw-btn { min-height:42px; padding:0 22px; border-radius:9px; border:0; font:inherit; font-weight:700; cursor:pointer; }
  .iw-btn-ok { background:var(--accent); color:#fff; }
  .iw-warning .iw-btn-ok { background:#B42318; }
  .iw-btn-cancel { background:var(--soft); color:var(--ink); }
  .iw-toasts { position:fixed; top:72px; right:16px; z-index:60; display:flex; flex-direction:column; gap:10px; max-width:380px; }
  .iw-toast { display:flex; gap:10px; align-items:flex-start; background:#fff; border:1px solid var(--line); border-left:4px solid #12B76A; border-radius:12px; padding:12px 12px 12px 14px; box-shadow:0 12px 32px -12px rgba(15,23,42,.3); transform:translateX(20px); opacity:0; transition:all .2s; }
  .iw-toast.iw-show { transform:none; opacity:1; }
  .iw-toast.iw-error { border-left-color:#F04438; }
  .iw-toast-icon svg { width:22px; height:22px; fill:none; stroke-width:4; stroke-linecap:round; stroke:#12B76A; }
  .iw-toast.iw-error .iw-toast-icon svg { stroke:#F04438; }
  .iw-toast-icon svg circle:first-child { stroke-opacity:.25; }
  .iw-toast-text { flex:1; font-size:.93rem; }
  .iw-toast-x { background:none; border:0; font-size:1.3rem; line-height:1; cursor:pointer; color:#94A3B8; }
  /* IW-050y: filter links as tabs, calmer tables */
  main p:has(> a[aria-current]) { font-size:0; display:flex; flex-wrap:wrap; gap:6px; margin:4px 0 18px; }
  main p:has(> a[aria-current]) > a { font-size:.88rem; font-weight:600; padding:7px 14px; border-radius:999px; border:1px solid var(--line); background:#fff; color:var(--ink); text-decoration:none; }
  main p:has(> a[aria-current]) > a:hover { border-color:#111; }
  main p:has(> a[aria-current]) > a[aria-current="page"] { background:#111; color:#fff; border-color:#111; }
  th { background:#FAFAF8; font-size:.74rem; letter-spacing:.6px; text-transform:uppercase; color:#80868B; }
  tbody tr:hover td { background:#FCFCFB; }
  td { vertical-align:top; }
  main > h1 { letter-spacing:-.5px; }
  .state { display:inline-block; font-size:.8rem; font-weight:600; padding:3px 10px; border-radius:999px; }
  .state.ok { background:#ECFDF3; color:#067647; } .state.wait { background:#FFFAEB; color:#B54708; } .state.bad { background:#FEF3F2; color:#B42318; }
</style>
</head>
<body data-iw-ok="{{ __('admin.ui_ok') }}" data-iw-yes="{{ __('admin.ui_yes') }}" data-iw-cancel="{{ __('admin.ui_cancel') }}" data-iw-sure="{{ __('admin.ui_sure') }}" data-iw-sure-body="{{ __('admin.ui_sure_body') }}" data-iw-error-title="{{ __('admin.ui_check') }}" data-iw-close="{{ __('admin.ui_close') }}">
@auth('staff')
@php
  $langs = ['en' => 'EN', 'si' => 'සිං', 'ta' => 'தமி'];
  $me = auth('staff')->user();
  $P = \App\Domain\Staff\Support\StaffPermission::class;
  $has = fn (...$perms) => collect($perms)->contains(fn ($x) => $me->hasPermission(constant($P.'::'.$x)));
  $link = fn (string $route, string $label, string $active) => ['route' => $route, 'label' => $label, 'active' => $active];
  // Grouped menu (IW-050s); every page still checks its own permission on the server.
  $groups = array_filter([
    __('admin.grp.overview') => [$link('admin.dashboard', __('admin.nav.overview'), 'admin.dashboard'), $link('admin.approvals.index', __('admin.nav.approvals'), 'admin.approvals.*')],
    __('admin.grp.marketplace') => $has('ModerationAct', 'SupportCases') ? [
      $link('admin.requests.index', __('admin.nav.requests'), 'admin.requests.*'), $link('admin.materials.index', __('admin.nav.materials'), 'admin.materials.*'),
      $link('admin.rentals.index', __('admin.nav.rentals'), 'admin.rentals.*'), $link('admin.labour.index', __('admin.nav.labour'), 'admin.labour.*'),
      $link('admin.property.index', __('admin.nav.property'), 'admin.property.*'), $link('admin.employment.index', __('admin.nav.employment'), 'admin.employment.*'),
      $link('admin.reviews.index', __('admin.nav.reviews'), 'admin.reviews.*'),
    ] : [],
    __('admin.grp.trust') => array_values(array_filter([
      $has('ModerationAct', 'VerificationReview', 'SupportCases') ? $link('admin.providers.index', __('admin.nav.providers'), 'admin.providers.*') : null,
      $has('VerificationReview') ? $link('admin.verification.index', __('admin.nav.verification'), 'admin.verification.*') : null,
      $has('ModerationAct', 'SupportCases') ? $link('admin.safety.index', __('admin.nav.safety'), 'admin.safety.*') : null,
      $has('SupportCases') ? $link('admin.support.index', __('admin.nav.support'), 'admin.support.*') : null,
      $has('PrivacyManage') ? $link('admin.privacy.requests', __('admin.nav.privacy_requests'), 'admin.privacy.requests*') : null,
      $has('PrivacyManage') ? $link('admin.privacy.holds', __('admin.nav.holds'), 'admin.privacy.holds*') : null,
    ])),
    __('admin.grp.money') => array_values(array_filter([
      $has('FinancePrepare', 'FinanceApprove') ? $link('admin.billing.index', __('admin.nav.billing'), 'admin.billing.*') : null,
      $has('FinancePrepare', 'FinanceApprove') ? $link('admin.finance.index', __('admin.nav.finance'), 'admin.finance.*') : null,
      $has('ContentPublish', 'FinanceApprove', 'ModerationAct') ? $link('admin.ads.index', __('admin.nav.ads'), 'admin.ads.*') : null,
    ])),
    __('admin.grp.content') => array_values(array_filter([
      $has('ContentPublish', 'ContentDraft') ? $link('admin.categories.index', __('admin.nav.categories'), 'admin.categories.*') : null,
      $has('ContentPublish', 'ContentDraft') ? $link('admin.content.legal', __('admin.nav.legal'), 'admin.content.legal*') : null,
      $has('ContentPublish') ? $link('admin.content.help', __('admin.nav.help'), 'admin.content.help*') : null,
    ])),
    __('admin.grp.system') => array_values(array_filter([
      $has('ConfigView') ? $link('admin.settings.index', __('admin.nav.settings'), 'admin.settings.*') : null,
      $has('ConfigView') ? $link('admin.notifications.index', __('admin.nav.notifications'), 'admin.notifications.*') : null,
      $has('StaffView') ? $link('admin.staff.index', __('admin.nav.staff'), 'admin.staff.*') : null,
      $has('SystemHealth') ? $link('admin.integrations.index', __('admin.nav.integrations'), 'admin.integrations.*') : null,
      $has('AuditView') ? $link('admin.audit.index', __('admin.nav.audit'), 'admin.audit.*') : null,
      $link('admin.security', __('admin.my_security'), 'admin.security'),
    ])),
  ]);
@endphp
<div class="shell">
  <aside class="sidebar">
    <a class="sb-brand" href="{{ route('admin.dashboard') }}"><span><span class="wm">IRONWORKS<i>.LK</i></span><small>{{ __('admin.console') }}</small></span></a>
    {{-- IW-132: on a phone the menu folds away behind one button (no script: a checkbox and its label). --}}
    <input type="checkbox" id="sb-toggle" class="sb-toggle"><label for="sb-toggle" class="sb-btn">{{ __('admin.menu') }}</label>
    <nav class="side" aria-label="{{ __('admin.navigation') }}">
      @foreach ($groups as $title => $items)
        <div class="sb-group"><h2>{{ $title }}</h2>
          @foreach ($items as $l)<a class="sb" href="{{ route($l['route']) }}" @if (request()->routeIs($l['active'])) aria-current="page" @endif>{{ $l['label'] }}</a>@endforeach
        </div>
      @endforeach
    </nav>
  </aside>
  <div>
    <header class="topbar">
      <span class="crumb">@yield('title')</span>
      <span class="right">
        <details class="lang-menu"><summary aria-label="{{ __('admin.language') }}">{{ $langs[app()->getLocale()] ?? 'EN' }} ▾</summary><span class="lang-list">@foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)<a href="?lang={{ $code }}" lang="{{ $code }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</a>@endforeach</span></details>
        <span class="who"><i>{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</i>{{ $me->name }}</span>
        <form method="post" action="{{ route('admin.logout') }}" class="inline">@csrf <button class="link" type="submit">{{ __('admin.sign_out') }}</button></form>
      </span>
    </header>
    <div class="content">
      <main class="@yield('main_class')">
        @if (session('status'))<p class="status" role="status" data-iw-flash="success">{{ session('status') }}</p>@endif
        @error('action')<p class="error" role="alert">{{ $message }}</p>@enderror
        @yield('content')
      </main>
    </div>
  </div>
</div>
@else
@php
  $langs = ['en' => 'EN', 'si' => 'සිං', 'ta' => 'தமி'];
@endphp
<div class="guest">
  <span class="sb-brand"><span><span class="wm">IRONWORKS<i>.LK</i></span><small>{{ __('admin.console') }}</small></span></span>
  <main class="@yield('main_class')">
    @if (session('status'))<p class="status" role="status">{{ session('status') }}</p>@endif
    @error('action')<p class="error" role="alert">{{ $message }}</p>@enderror
    @yield('content')
  </main>
  <details class="lang-menu"><summary aria-label="{{ __('admin.language') }}">{{ $langs[app()->getLocale()] ?? 'EN' }} ▾</summary><span class="lang-list">@foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)<a href="?lang={{ $code }}" lang="{{ $code }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</a>@endforeach</span></details>
</div>
@endauth
<script src="/js/iw-ui.js" nonce="{{ $cspNonce ?? '' }}" defer></script>
</body>
</html>
