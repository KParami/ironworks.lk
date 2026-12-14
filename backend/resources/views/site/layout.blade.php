@php
  $loc = app()->getLocale();
  $theme = $site['theme']['light'] ?? [];
  // Theme colours are validated as #RRGGBB in Settings (IW-027); anything else falls back to the defaults.
  $c = fn (string $k, string $d) => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($theme[$k] ?? '')) === 1 ? $theme[$k] : $d;
  $loc3 = fn ($v) => is_array($v) ? (($v[$loc] ?? '') !== '' ? $v[$loc] : ($v['en'] ?? '')) : '';
@endphp
<!DOCTYPE html>
<html lang="{{ $loc }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', __('site.tagline')) · {{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}</title>
<meta name="description" content="@yield('description', __('site.meta_description'))">
@if (($siteSeo['robots'] ?? 'noindex, nofollow') !== 'index' || View::hasSection('noindex'))
<meta name="robots" content="{{ View::hasSection('noindex') ? 'noindex, nofollow' : ($siteSeo['robots'] ?? 'noindex, nofollow') }}">
@else
<link rel="canonical" href="{{ $siteSeo['canonical'] }}">
@foreach ($siteSeo['alternates'] as $hl => $href)<link rel="alternate" hreflang="{{ $hl }}" href="{{ $href }}">
@endforeach
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}">
<meta property="og:title" content="@yield('title', __('site.tagline'))">
<meta property="og:description" content="@yield('description', __('site.meta_description'))">
<meta property="og:url" content="{{ $siteSeo['canonical'] }}">
<meta property="og:locale" content="{{ ['en' => 'en_LK', 'si' => 'si_LK', 'ta' => 'ta_LK'][$loc] ?? 'en_LK' }}">
@endif
<style nonce="{{ $cspNonce }}">
  /* Design tokens (IW-050r, design canvas "WebHome"). Published theme colours (Settings) still override the brand ones. */
  :root { --primary:{{ $c('primary', '#1E2640') }}; --on-primary:{{ $c('on_primary', '#FFFFFF') }}; --accent:{{ $c('secondary', '#C2410C') }}; --on-accent:{{ $c('on_secondary', '#FFFFFF') }};
          --bg:{{ $c('background', '#F6F7FB') }}; --ink:{{ $c('on_background', '#1E2640') }}; --card:{{ $c('surface', '#FFFFFF') }}; --on-card:{{ $c('on_surface', '#1E2640') }};
          --brand-orange:#FF5A00; --muted:#5B6478; --line:#E4E7EE; --soft:#F3F5F9; --tint:#FFF1E8; --danger:#A1271B; --ok:#1C6B3A;
          --radius:18px; --shadow:0 1px 2px rgba(30,38,64,.04), 0 8px 24px rgba(30,38,64,.06); }
  * { box-sizing:border-box; }
  html { -webkit-text-size-adjust:100%; }
  body { margin:0; font:17px/1.6 Inter, system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Sinhala", "Noto Sans Tamil", sans-serif; color:var(--ink); background:var(--bg); }
  a { color:var(--accent); text-underline-offset:3px; }
  img { max-width:100%; }
  .skip { position:absolute; left:-999px; top:8px; background:var(--card); padding:8px 12px; border-radius:8px; z-index:20; }
  .skip:focus { left:8px; }
  /* Header */
  .site-head { position:sticky; top:0; z-index:10; background:rgba(255,255,255,.96); backdrop-filter:saturate(1.4) blur(8px); border-bottom:1px solid var(--line); }
  .bar { max-width:1180px; margin:0 auto; padding:12px 20px; display:flex; gap:16px; align-items:center; }
  .brand { font-weight:900; letter-spacing:-.5px; text-decoration:none; font-size:1.35rem; color:var(--primary); white-space:nowrap; }
  .brand span { color:var(--brand-orange); }
  .mainnav { display:flex; gap:2px; flex-wrap:nowrap; flex:1; min-width:0; }
  .mainnav a { color:var(--ink); text-decoration:none; font-weight:600; font-size:.93rem; padding:8px 9px; border-radius:10px; white-space:nowrap; }
  .mainnav a:hover { background:var(--soft); }
  .mainnav a[aria-current="page"] { background:var(--tint); color:var(--accent); }
  .head-end { display:flex; gap:8px; align-items:center; margin-left:auto; }
  .langs { display:flex; gap:2px; background:var(--soft); border-radius:10px; padding:3px; }
  .langs a { color:var(--ink); text-decoration:none; font-size:.85rem; font-weight:600; padding:4px 9px; border-radius:8px; }
  .langs a[aria-current="true"] { background:var(--card); box-shadow:0 1px 3px rgba(30,38,64,.12); }
  details.menu { position:relative; }
  details.menu > summary { list-style:none; cursor:pointer; font-weight:700; font-size:.95rem; padding:9px 14px; border-radius:12px; border:1.5px solid var(--line); background:var(--card); color:var(--ink); white-space:nowrap; }
  details.menu > summary::-webkit-details-marker { display:none; }
  details.menu > summary::after { content:" ▾"; font-size:.8em; }
  details.menu[open] > summary { border-color:var(--primary); }
  .menu-panel { position:absolute; right:0; top:calc(100% + 8px); min-width:260px; background:var(--card); border:1px solid var(--line); border-radius:16px; box-shadow:var(--shadow); padding:8px; display:flex; flex-direction:column; }
  .menu-panel a, .menu-panel button.link { display:block; text-align:left; color:var(--ink); text-decoration:none; padding:9px 12px; border-radius:10px; font-weight:500; }
  .menu-panel a:hover, .menu-panel button.link:hover { background:var(--soft); }
  .menu-panel hr { border:0; border-top:1px solid var(--line); margin:6px 4px; }
  .menu-panel form { margin:0; }
  .head-cta { display:inline-flex; align-items:center; min-height:42px; padding:0 16px; border-radius:12px; background:var(--accent); color:var(--on-accent); font-weight:700; text-decoration:none; white-space:nowrap; font-size:.95rem; }
  .head-cta.dark { background:var(--primary); color:var(--on-primary); }
  details.navmenu { display:none; }
  @media (max-width: 1220px) {
    .mainnav { display:none; }
    details.navmenu { display:block; }
    .bar { flex-wrap:wrap; }
  }
  /* Signed in: My business and My account need room, so the section links fold into Menu earlier. */
  @media (max-width: 1380px) { .signed .mainnav { display:none; } .signed details.navmenu { display:block; } }
  @media (max-width: 560px) { .langs a { padding:4px 6px; } .head-cta { padding:0 12px; } .brand { font-size:1.15rem; } }
  /* Page */
  main { max-width:1180px; margin:28px auto; padding:0 20px; }
  .narrow { max-width:560px; margin:0 auto; }
  .card { background:var(--card); color:var(--on-card); border:1px solid var(--line); border-radius:var(--radius); padding:24px; margin-bottom:16px; box-shadow:0 1px 2px rgba(30,38,64,.03); }
  a.card { display:block; text-decoration:none; color:inherit; transition:box-shadow .15s, border-color .15s, transform .15s; }
  a.card:hover { box-shadow:var(--shadow); border-color:#D3D8E2; transform:translateY(-1px); }
  h1 { font-size:2rem; line-height:1.2; letter-spacing:-.5px; margin:0 0 12px; }
  h2 { font-size:1.25rem; line-height:1.3; margin:0 0 8px; }
  h3 { font-size:1.05rem; margin:0 0 6px; }
  label { display:block; font-weight:600; margin:14px 0 6px; font-size:.95rem; }
  input, select, textarea { width:100%; padding:12px 14px; font-size:1rem; border:1.5px solid var(--line); border-radius:12px; font-family:inherit; background:var(--soft); color:var(--ink); }
  input:focus, select:focus, textarea:focus { background:var(--card); border-color:var(--primary); }
  input:focus, button:focus, a:focus, select:focus, textarea:focus, summary:focus { outline:3px solid #F2B705; outline-offset:2px; }
  input[type=checkbox], input[type=radio] { width:auto; }
  .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; margin-top:16px; min-height:48px; padding:12px 22px; background:var(--accent); color:var(--on-accent); border:0; border-radius:12px; font-size:1rem; font-weight:700; cursor:pointer; text-decoration:none; font-family:inherit; }
  .btn:hover { filter:brightness(.95); }
  .btn.secondary { background:var(--primary); color:var(--on-primary); }
  .btn.ghost { background:transparent; color:var(--primary); border:1.5px solid var(--line); }
  button.link { background:none; border:0; text-decoration:underline; cursor:pointer; font:inherit; padding:0; color:var(--accent); }
  .error { color:var(--danger); margin-top:8px; }
  .status { color:var(--ok); background:#E7F5EC; border-radius:12px; padding:10px 14px; }
  .muted { color:var(--muted); }
  .grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:16px; }
  .ad { position:relative; display:block; text-decoration:none; color:inherit; }
  .ad img { width:100%; height:auto; display:block; border-radius:12px; }
  .sponsored { display:inline-block; font-size:.75rem; font-weight:800; padding:2px 8px; border-radius:6px; background:var(--tint); color:#A63A00; }
  .notice { background:#FFF7ED; color:#7C2D12; border:1px solid #FDBA74; border-radius:14px; padding:12px 16px; margin-bottom:16px; }
  .families { columns: 2 340px; column-gap:16px; }
  .families .card { break-inside: avoid; }
  .families ul { margin:8px 0 0; padding:0; list-style:none; }
  .families li a { display:block; padding:6px 0; color:var(--ink); text-decoration:none; border-bottom:1px dashed var(--line); }
  .families li a:hover { color:var(--accent); }
  .fam-head { display:flex; gap:14px; align-items:center; }
  .ill { width:56px; height:56px; flex-shrink:0; border-radius:16px; background:var(--soft); display:flex; align-items:center; justify-content:center; }
  .ill img { width:40px; height:40px; }
  .prewrap { white-space:pre-wrap; }
  /* Search filters and result cards, as in the app (IW-050r) */
  .filters { display:grid; grid-template-columns:repeat(auto-fill, minmax(210px, 1fr)); gap:4px 14px; align-items:end; }
  .filters .f label { margin-top:6px; }
  .filters .f-check { align-self:center; padding-top:22px; } .filters .f-check label { font-weight:500; margin:0; }
  .filters .f-btn .btn { margin:0; width:100%; }
  .card-head { display:flex; gap:12px; align-items:center; margin-bottom:6px; }
  .card-head h2 { margin:0; font-size:1.1rem; }
  .grid .card h2 a, .card-head h2 a { color:var(--ink); text-decoration:none; }
  .grid .card h2 a:hover, .card-head h2 a:hover { color:var(--accent); }
  .grid .card ul { padding-left:18px; margin:8px 0 0; }
  .ill.sm { width:48px; height:48px; border-radius:14px; } .ill.sm img { width:34px; height:34px; }
  .avatar { width:48px; height:48px; flex-shrink:0; border-radius:14px; color:#fff; font-weight:800; display:flex; align-items:center; justify-content:center; font-size:1rem; }
  .avatar.a0 { background:#C2410C; } .avatar.a1 { background:#2F6FCC; } .avatar.a2 { background:#1C7A4A; } .avatar.a3 { background:#6B4BB8; } .avatar.a4 { background:#1E2640; }
  .verified { display:inline-block; font-size:.75rem; font-weight:800; padding:2px 8px; border-radius:6px; background:#E7F5EC; color:#1C6B3A; }
  table { border-collapse:collapse; }
  .pill { display:inline-block; font-size:.8rem; font-weight:600; padding:2px 10px; border-radius:999px; background:var(--bg); border:1px solid var(--line); vertical-align:middle; }
  .pill.ok { color:var(--ok); border-color:var(--ok); }
  .pt-head { display:flex; gap:16px; align-items:flex-end; justify-content:space-between; flex-wrap:wrap; margin-bottom:16px; }
  .pt-head .btn { margin-top:0; }
  .pt-kicker { margin:0; font-weight:700; text-transform:uppercase; letter-spacing:.06em; font-size:.8rem; }
  .pt-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:16px; }
  .pt-section h2 { margin-bottom:2px; }
  .pt-stats { display:grid; grid-template-columns:repeat(auto-fit, minmax(120px, 1fr)); gap:10px; margin:12px 0; }
  .pt-stat { background:var(--bg); border-radius:10px; padding:12px; }
  .pt-stat dt { font-size:.85rem; line-height:1.3; }
  .pt-stat dd { margin:4px 0 0; font-size:1.6rem; font-weight:800; }
  .pt-roles { margin:8px 0; padding-left:20px; }
  .bz-nav { display:flex; gap:16px; flex-wrap:wrap; margin-bottom:16px; }
  .bz-nav a[aria-current="page"] { font-weight:700; text-decoration:none; border-bottom:2px solid var(--accent); }
  .bz-row { display:flex; gap:12px; justify-content:space-between; align-items:center; text-decoration:none; color:inherit; padding:16px 20px; }
  .bz-actions { display:flex; gap:12px; align-items:center; flex-wrap:wrap; }
  .bz-3 { display:grid; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); gap:12px; }
  .bz-svc { border:1px solid var(--line); border-radius:10px; margin:0 0 10px; padding:8px 12px 12px; display:grid; grid-template-columns:2fr 1fr 1fr 1fr 2fr; gap:8px; }
  .bz-svc legend { font-weight:600; font-size:.9rem; }
  .bz-checks { display:grid; grid-template-columns:repeat(auto-fill, minmax(170px, 1fr)); gap:4px 12px; }
  .bz-checks label { font-weight:400; margin:4px 0; }
  .bz-checks input, .bz-svc input[type=checkbox] { width:auto; }
  .bz-table { width:100%; border-collapse:collapse; margin-top:12px; font-size:.95rem; }
  .bz-table th, .bz-table td { text-align:left; padding:8px; border-bottom:1px solid var(--line); vertical-align:top; }
  .bz-issue { border-top:1px solid var(--line); padding-top:8px; margin-top:8px; }
  .bz-actions form { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
  .bz-actions input { width:auto; min-width:200px; }
  .pt-links { display:flex; gap:8px; flex-wrap:wrap; margin:12px 0 0; }
  .pt-links a { text-decoration:none; font-weight:600; padding:8px 12px; border-radius:10px; background:var(--soft); color:var(--ink); } .pt-links a:hover { background:var(--tint); color:var(--accent); }
  .pt-stat { border:1px solid var(--line); }
  @media (max-width: 720px) { .bz-svc { grid-template-columns:1fr; } }
  .ss-roles { list-style:none; padding:0; margin:0; } .ss-roles li { display:flex; gap:12px; justify-content:space-between; align-items:center; padding:12px 0; border-top:1px solid var(--line); } .ss-roles form { margin:0; }

  /* Home (design canvas "WebHome") */
  .hero { position:relative; overflow:hidden; background:linear-gradient(135deg, #1E2640 0%, #2B3657 60%, #34406A 100%); color:#fff; border-radius:28px; padding:48px 40px; margin-bottom:28px; display:grid; grid-template-columns:1.2fr .8fr; gap:24px; align-items:center; }
  .hero h1 { color:#fff; font-size:2.6rem; letter-spacing:-1px; }
  .hero p { color:#C9CFDD; font-size:1.1rem; max-width:620px; }
  .hero .muted { color:#AEB6C8; font-size:.95rem; }
  .hero-search { display:flex; gap:8px; background:#fff; border-radius:16px; padding:6px; margin-top:20px; max-width:620px; }
  .hero-search input { border:0; background:transparent; font-size:1.05rem; }
  .hero-search input:focus { outline:none; }
  .hero-search:focus-within { outline:3px solid #F2B705; outline-offset:2px; }
  .hero-search .btn { margin:0; white-space:nowrap; }
  .hero-art { display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; }
  .hero-art span { aspect-ratio:1; border-radius:20px; background:rgba(255,255,255,.08); display:flex; align-items:center; justify-content:center; }
  .hero-art img { width:58%; height:auto; }
  .hero-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
  .hero-actions .btn.ghost { color:#fff; border-color:rgba(255,255,255,.35); }
  .section-head { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; margin:32px 0 14px; }
  .section-head h2 { font-size:1.5rem; letter-spacing:-.3px; margin:0; }
  .tiles { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:14px; }
  .tile { display:flex; flex-direction:column; align-items:center; gap:10px; text-align:center; text-decoration:none; color:var(--ink); background:var(--card); border:1px solid var(--line); border-radius:20px; padding:20px 12px; font-weight:700; transition:box-shadow .15s, transform .15s; }
  .tile:hover { box-shadow:var(--shadow); transform:translateY(-2px); }
  .tile .ill { width:72px; height:72px; border-radius:20px; }
  .tile .ill img { width:50px; height:50px; }
  .tile small { color:var(--muted); font-weight:500; font-size:.85rem; line-height:1.35; }
  .bg-services { background:#FFEFE5; } .bg-hardware { background:#FFF3E2; } .bg-rental { background:#FFF7D9; } .bg-labour { background:#E9F1FF; } .bg-property { background:#E8F6EE; } .bg-jobs { background:#F6EDE3; } .bg-quotes { background:#EAF6EE; } .bg-providers { background:#E9F1FF; }
  .steps { display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:16px; counter-reset:step; }
  .step { position:relative; padding-top:28px; }
  .step::before { counter-increment:step; content:counter(step); position:absolute; top:-14px; left:24px; width:34px; height:34px; border-radius:17px; background:var(--accent); color:#fff; font-weight:800; display:flex; align-items:center; justify-content:center; }
  .trust { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:16px; }
  .trust .card { display:flex; gap:14px; align-items:flex-start; }
  .band { background:var(--card); border:1px solid var(--line); border-radius:24px; padding:28px; display:flex; gap:20px; align-items:center; justify-content:space-between; flex-wrap:wrap; margin-top:32px; }
  .band h2 { margin:0 0 4px; }
  @media (max-width: 860px) { .hero { grid-template-columns:1fr; padding:32px 22px; border-radius:22px; } .hero h1 { font-size:2rem; } .hero-art { display:none; } }
  @media (max-width: 520px) { .hero-search { flex-direction:column; } h1 { font-size:1.6rem; } }
  /* Footer */
  .site-foot { background:#1E2640; color:#C9CFDD; margin-top:56px; }
  .site-foot .cols { max-width:1180px; margin:0 auto; padding:40px 20px 16px; display:grid; grid-template-columns:2fr 1fr 1fr; gap:28px; }
  .site-foot a { color:#fff; text-decoration:none; }
  .site-foot a:hover { text-decoration:underline; }
  .site-foot h2 { color:#fff; font-size:1rem; margin:0 0 10px; }
  .site-foot ul { list-style:none; margin:0; padding:0; } .site-foot li { margin:6px 0; }
  .site-foot .brand { color:#fff; font-size:1.3rem; }
  .site-foot .fine { max-width:1180px; margin:0 auto; padding:16px 20px 28px; border-top:1px solid rgba(255,255,255,.12); font-size:.85rem; color:#AEB6C8; }
  @media (max-width: 760px) { .site-foot .cols { grid-template-columns:1fr; } }
</style>
</head>
<body>
<a class="skip" href="#main">{{ __('site.skip_to_content') }}</a>
@php
  // Main sections; modules switched off are left out (IW-050r).
  $navLinks = array_filter([
  ['site.services', route('site.services'), __('site.services'), true],
  ['site.providers', route('site.providers'), __('site.nav_providers'), true],
  ['site.materials.index', $siteMaterials ? route('site.materials.index') : null, __('site.nav_materials'), $siteMaterials],
  ['site.rentals.index', $siteRentals ? route('site.rentals.index') : null, __('site.nav_rentals'), $siteRentals],
  ['site.labour.create', $siteLabour ? route('site.labour.create') : null, __('site.nav_labour'), $siteLabour],
  ['site.property.index', $siteProperty ? route('site.property.index') : null, __('site.nav_property'), $siteProperty],
  ['site.jobs.index', $siteJobs ? route('site.jobs.index') : null, __('site.jb_nav'), $siteJobs],
], fn ($l) => $l[3]);
@endphp
<header class="site-head{{ $siteUser ? ' signed' : '' }}">
  <div class="bar">
    <a class="brand" href="{{ route('site.home') }}" aria-label="{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}">IRONWORKS<span>.LK</span></a>
    <nav class="mainnav" aria-label="{{ __('site.nav_main') }}">
      @foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>@endforeach
    </nav>
    <div class="head-end">
      <details class="menu navmenu">
        <summary>{{ __('site.nav_menu') }}</summary>
        <div class="menu-panel">@foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach</div>
      </details>
      <nav class="langs" aria-label="{{ __('site.language') }}">
        @foreach (['en' => 'EN', 'si' => 'සිං', 'ta' => 'தமி'] as $code => $short)
          <a href="?lang={{ $code }}" lang="{{ $code }}" title="{{ ['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'][$code] }}" @if ($loc === $code) aria-current="true" @endif>{{ $short }}</a>
        @endforeach
      </nav>
      @if ($siteUser)
        @if ($sitePortal ?? false)<a class="head-cta dark" href="{{ route('site.portal.home') }}" id="nav-portal">{{ __('site.pt_nav') }}</a>@endif
        <details class="menu" id="account-menu">
          <summary>{{ __('site.my_account') }}</summary>
          <div class="menu-panel">
            <a href="{{ route('site.account') }}">{{ __('site.my_account') }}</a>
            <a href="{{ route('site.requests.index') }}">{{ __('site.my_requests') }}</a>
            @if ($siteRentals)<a href="{{ route('site.rentals.mine') }}">{{ __('site.my_rentals') }}</a>@endif
            @if ($siteMaterials)<a href="{{ route('site.materials.mine') }}">{{ __('site.my_orders') }}</a>@endif
            @if ($siteMaterials)<a href="{{ route('site.rfqs.index') }}">{{ __('site.rfq_mine') }}</a>@endif
            @if ($siteLabour)<a href="{{ route('site.labour.mine') }}">{{ __('site.lab_my') }}</a>@endif
            @if ($siteProperty)<a href="{{ route('site.property.mine') }}">{{ __('site.pr_my') }}</a>@endif
            @if ($siteLease)<a href="{{ route('site.property.leases') }}">{{ __('site.ls_my') }}</a>@endif
            @if ($siteProperty)<a href="{{ route('site.property.saved') }}">{{ __('site.pr_saved') }}</a>@endif
            @if ($siteJobs)<a href="{{ route('site.jobs.mine') }}">{{ __('site.jb_my') }}</a>@endif
            @if ($siteSafety)<a href="{{ route('site.safety.blocks') }}">{{ __('site.sf_blocked_accounts') }}</a>@endif
            @unless ($sitePortal ?? false)<a href="{{ route('site.portal.start') }}">{{ __('site.ss_title') }}</a>@endunless
            <hr>
            <form method="post" action="{{ route('site.sign-out') }}">@csrf <button class="link" type="submit">{{ __('site.sign_out') }}</button></form>
          </div>
        </details>
      @else
        <a class="head-cta" href="{{ route('site.sign-in') }}">{{ __('site.sign_in') }}</a>
      @endif
    </div>
  </div>
</header>
<main id="main">
  @if (($site['announcement.enabled'] ?? false) && $loc3($site['announcement.text'] ?? null) !== '')
    <div class="notice" role="status">{{ $loc3($site['announcement.text']) }}</div>
  @endif
  @if ($sitePendingPolicies && ! request()->routeIs('site.policies*'))
    <div class="notice" role="status">{{ __('site.policies_banner') }} <a href="{{ route('site.policies') }}">{{ __('site.policies_review') }}</a></div>
  @endif
  @if (session('status'))<p class="status" role="status">{{ session('status') }}</p>@endif
  @yield('content')
</main>
<footer class="site-foot">
  <div class="cols">
    <div>
      <a class="brand" href="{{ route('site.home') }}">IRONWORKS<span>.LK</span></a>
      <p>{{ __('site.foot_about') }}</p>
      <p><strong>{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}</strong>@if (($site['company.legal_name'] ?? '') !== '') · {{ $site['company.legal_name'] }}@endif
        @if (($site['company.registration_no'] ?? '') !== '') · {{ __('site.reg_no') }} {{ $site['company.registration_no'] }}@endif</p>
      @if ($loc3($site['company.address'] ?? null) !== '')<p>{{ $loc3($site['company.address']) }}</p>@endif
      <p>@if (($site['company.phone'] ?? '') !== ''){{ $site['company.phone'] }} · @endif @if (($site['company.email'] ?? '') !== '')<a href="mailto:{{ $site['company.email'] }}">{{ $site['company.email'] }}</a>@endif</p>
    </div>
    <div>
      <h2>{{ __('site.foot_explore') }}</h2>
      <ul>@foreach ($navLinks as [$name, $href, $label])<li><a href="{{ $href }}">{{ $label }}</a></li>@endforeach</ul>
    </div>
    <div>
      <h2>{{ __('site.foot_help') }}</h2>
      <ul>
        <li><a href="{{ route('site.help') }}">{{ __('site.help') }}</a></li>
        @if ($siteUser)<li><a href="{{ route('site.portal.start') }}">{{ __('site.ss_title') }}</a></li>@endif
        @foreach ($siteLegal as $ld)<li><a href="{{ route('site.legal', $ld->kind) }}">{{ $ld->text('title', $loc) }}</a></li>@endforeach
      </ul>
    </div>
  </div>
  <p class="fine">{{ __('site.sponsored_note') }}</p>
</footer>
</body>
</html>
