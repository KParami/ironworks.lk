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
  :root { --primary:{{ $c('primary', '#2B2D31') }}; --on-primary:{{ $c('on_primary', '#FFFFFF') }}; --accent:{{ $c('secondary', '#C2410C') }}; --on-accent:{{ $c('on_secondary', '#FFFFFF') }};
          --bg:{{ $c('background', '#F3F4F6') }}; --ink:{{ $c('on_background', '#2B2D31') }}; --card:{{ $c('surface', '#FFFFFF') }}; --on-card:{{ $c('on_surface', '#2B2D31') }};
          --line:#d1d5db; --danger:#a1271b; --ok:#1f6f3f; }
  * { box-sizing:border-box; }
  body { margin:0; font:17px/1.6 system-ui, "Noto Sans Sinhala", "Noto Sans Tamil", sans-serif; color:var(--ink); background:var(--bg); }
  a { color:var(--accent); }
  header { background:var(--primary); color:var(--on-primary); }
  .bar { max-width:1100px; margin:0 auto; padding:12px 16px; display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap; }
  header a, header button { color:var(--on-primary); }
  .brand { font-weight:800; letter-spacing:.5px; text-decoration:none; font-size:1.15rem; }
  nav.langs a { margin-left:10px; }
  nav.langs a[aria-current="true"] { font-weight:700; text-decoration:none; border-bottom:2px solid var(--accent); }
  .user { display:flex; gap:10px; align-items:center; }
  form.inline { display:inline; }
  main { max-width:1100px; margin:24px auto; padding:0 16px; }
  .narrow { max-width:520px; margin:0 auto; }
  .card { background:var(--card); color:var(--on-card); border:1px solid var(--line); border-radius:12px; padding:24px; margin-bottom:16px; }
  h1 { font-size:1.6rem; line-height:1.3; margin:0 0 12px; }
  h2 { font-size:1.2rem; margin:0 0 8px; }
  label { display:block; font-weight:600; margin:14px 0 6px; }
  textarea { width:100%; padding:12px; font-size:1rem; border:1px solid var(--line); border-radius:8px; font-family:inherit; }
  input, select { width:100%; padding:12px; font-size:1rem; border:1px solid var(--line); border-radius:8px; font-family:inherit; }
  input:focus, button:focus, a:focus, select:focus { outline:3px solid #f2b705; outline-offset:2px; }
  .btn { display:inline-block; margin-top:16px; min-height:48px; padding:12px 22px; background:var(--accent); color:var(--on-accent); border:0; border-radius:8px; font-size:1rem; cursor:pointer; text-decoration:none; font-family:inherit; }
  .btn.secondary { background:var(--primary); color:var(--on-primary); }
  button.link { background:none; border:0; text-decoration:underline; cursor:pointer; font:inherit; padding:0; }
  .error { color:var(--danger); margin-top:8px; }
  .status { color:var(--ok); }
  .muted { opacity:.8; }
  .hero { background:var(--card); border-radius:16px; padding:32px 24px; margin-bottom:20px; border:1px solid var(--line); }
  .grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:16px; }
  .ad { position:relative; display:block; text-decoration:none; color:inherit; }
  .ad img { width:100%; height:auto; display:block; border-radius:10px 10px 0 0; }
  .sponsored { display:inline-block; font-size:.8rem; padding:1px 8px; border-radius:4px; background:var(--bg); color:var(--ink); border:1px solid var(--line); }
  .notice { background:#fff7ed; color:#7c2d12; border:1px solid #fdba74; border-radius:10px; padding:12px 16px; margin-bottom:16px; }
  .families { columns: 2 320px; column-gap:16px; }
  .families .card { break-inside: avoid; }
  .families ul { margin:0; padding-left:20px; }
  .prewrap { white-space:pre-wrap; }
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
  .pt-links { display:flex; gap:14px; flex-wrap:wrap; margin:8px 0 0; }
  @media (max-width: 720px) { .bz-svc { grid-template-columns:1fr; } }
  footer { border-top:1px solid var(--line); margin-top:40px; }
  footer .bar { color:var(--ink); font-size:.9rem; display:block; }
  .ss-roles { list-style:none; padding:0; margin:0; } .ss-roles li { display:flex; gap:12px; justify-content:space-between; align-items:center; padding:12px 0; border-top:1px solid #E4E7EE; } .ss-roles form { margin:0; }
</style>
</head>
<body>
<header>
  <div class="bar">
    <a class="brand" href="{{ route('site.home') }}">{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}</a>
    <nav class="langs" aria-label="{{ __('site.language') }}">
      @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)
        <a href="?lang={{ $code }}" lang="{{ $code }}" @if ($loc === $code) aria-current="true" @endif>{{ $name }}</a>
      @endforeach
    </nav>
    <div class="user">
      <a href="{{ route('site.services') }}">{{ __('site.services') }}</a>
      <a href="{{ route('site.providers') }}">{{ __('site.providers') }}</a>
      @if ($siteRentals)<a href="{{ route('site.rentals.index') }}">{{ __('site.rentals') }}</a>@endif
      @if ($siteMaterials)<a href="{{ route('site.materials.index') }}">{{ __('site.materials') }}</a>@endif
      @if ($siteLabour)<a href="{{ route('site.labour.create') }}">{{ __('site.lab_hire') }}</a>@endif
      @if ($siteProperty)<a href="{{ route('site.property.index') }}">{{ __('site.pr_nav') }}</a>@endif
      @if ($siteJobs)<a href="{{ route('site.jobs.index') }}">{{ __('site.jb_nav') }}</a>@endif
      @if ($siteUser)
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
        @if ($sitePortal ?? false)<a href="{{ route('site.portal.home') }}" id="nav-portal">{{ __('site.pt_nav') }}</a>@endif
        <a href="{{ route('site.account') }}">{{ __('site.my_account') }}</a>
        <form method="post" action="{{ route('site.sign-out') }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.sign_out') }}</button></form>
      @else
        <a href="{{ route('site.sign-in') }}">{{ __('site.sign_in') }}</a>
      @endif
    </div>
  </div>
</header>
<main>
  @if (($site['announcement.enabled'] ?? false) && $loc3($site['announcement.text'] ?? null) !== '')
    <div class="notice" role="status">{{ $loc3($site['announcement.text']) }}</div>
  @endif
  @if ($sitePendingPolicies && ! request()->routeIs('site.policies*'))
    <div class="notice" role="status">{{ __('site.policies_banner') }} <a href="{{ route('site.policies') }}">{{ __('site.policies_review') }}</a></div>
  @endif
  @if (session('status'))<p class="status" role="status">{{ session('status') }}</p>@endif
  @yield('content')
</main>
<footer>
  <div class="bar">
    <p><strong>{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}</strong>@if (($site['company.legal_name'] ?? '') !== '') · {{ $site['company.legal_name'] }}@endif
      @if (($site['company.registration_no'] ?? '') !== '') · {{ __('site.reg_no') }} {{ $site['company.registration_no'] }}@endif</p>
    @if ($loc3($site['company.address'] ?? null) !== '')<p>{{ $loc3($site['company.address']) }}</p>@endif
    <p>@if (($site['company.phone'] ?? '') !== ''){{ $site['company.phone'] }} · @endif @if (($site['company.email'] ?? '') !== '')<a href="mailto:{{ $site['company.email'] }}">{{ $site['company.email'] }}</a>@endif</p>
    <p><a href="{{ route('site.help') }}">{{ __('site.help') }}</a>@foreach ($siteLegal as $ld) · <a href="{{ route('site.legal', $ld->kind) }}">{{ $ld->text('title', $loc) }}</a>@endforeach</p>
    <p class="muted">{{ __('site.sponsored_note') }}</p>
  </div>
</footer>
</body>
</html>
