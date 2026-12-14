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
  /* IW-050s professional look: deep navy, steel greys, one orange accent; line icons, no cartoons. Settings theme still overrides the brand colours. */
  :root { --primary:{{ $c('primary', '#0F1B2D') }}; --on-primary:{{ $c('on_primary', '#FFFFFF') }}; --accent:{{ $c('secondary', '#C2410C') }}; --on-accent:{{ $c('on_secondary', '#FFFFFF') }};
          --bg:{{ $c('background', '#F7F8FA') }}; --ink:{{ $c('on_background', '#0F172A') }}; --card:{{ $c('surface', '#FFFFFF') }}; --on-card:{{ $c('on_surface', '#0F172A') }};
          --navy:#0F1B2D; --navy-2:#16263D; --orange:#EA580C; --muted:#5B6576; --line:#E3E7ED; --soft:#F1F4F8; --tint:#FFF3EB; --danger:#B42318; --ok:#067647;
          --radius:14px; --shadow-sm:0 1px 2px rgba(15,23,42,.05); --shadow:0 1px 3px rgba(15,23,42,.06), 0 12px 32px -12px rgba(15,23,42,.16); }
  * { box-sizing:border-box; }
  html { -webkit-text-size-adjust:100%; }
  body { margin:0; font:16px/1.6 Inter, "Segoe UI", system-ui, -apple-system, Roboto, "Noto Sans Sinhala", "Iskoola Pota", "Noto Sans Tamil", "Nirmala UI", sans-serif; color:var(--ink); background:var(--bg); -webkit-font-smoothing:antialiased; }
  a { color:var(--accent); text-underline-offset:3px; }
  img { max-width:100%; }
  .sprite { position:absolute; width:0; height:0; overflow:hidden; }
  .ic { width:22px; height:22px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; flex-shrink:0; }
  .skip { position:absolute; left:-999px; top:8px; background:var(--card); padding:8px 12px; border-radius:8px; z-index:30; }
  .skip:focus { left:8px; }
  .container { max-width:1200px; margin:0 auto; padding:0 24px; }
  /* Header */
  .topline { background:var(--navy); color:#AAB4C3; font-size:.82rem; }
  .topline .container { display:flex; gap:20px; justify-content:space-between; align-items:center; min-height:36px; }
  .topline span { display:inline-flex; gap:6px; align-items:center; }
  .topline .ic { width:15px; height:15px; color:#F59E5B; }
  .langs { display:flex; gap:2px; }
  .langs a { color:#C7CFDB; text-decoration:none; font-weight:600; padding:3px 8px; border-radius:6px; }
  .langs a[aria-current="true"] { background:rgba(255,255,255,.12); color:#fff; }
  .site-head { position:sticky; top:0; z-index:20; background:rgba(255,255,255,.97); backdrop-filter:saturate(1.5) blur(10px); border-bottom:1px solid var(--line); }
  .site-head .container { display:flex; gap:22px; align-items:center; min-height:68px; }
  .brand { display:inline-flex; align-items:center; gap:10px; font-weight:800; letter-spacing:-.2px; text-decoration:none; font-size:1.2rem; color:var(--navy); white-space:nowrap; }
  .brand b { width:34px; height:34px; border-radius:9px; background:var(--navy); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:.85rem; letter-spacing:.5px; }
  .brand i { color:var(--orange); font-style:normal; }
  .mainnav { display:flex; gap:2px; flex:1; min-width:0; }
  .mainnav a { color:#334155; text-decoration:none; font-weight:600; font-size:.93rem; padding:9px 11px; border-radius:8px; white-space:nowrap; }
  .mainnav a:hover { color:var(--navy); background:var(--soft); }
  .mainnav a[aria-current="page"] { color:var(--accent); }
  .head-end { display:flex; gap:10px; align-items:center; margin-left:auto; }
  details.menu { position:relative; }
  details.menu > summary { list-style:none; cursor:pointer; font-weight:600; font-size:.93rem; padding:9px 14px; border-radius:10px; border:1px solid var(--line); background:var(--card); color:var(--ink); white-space:nowrap; }
  details.menu > summary::-webkit-details-marker { display:none; }
  details.menu > summary::after { content:""; display:inline-block; width:6px; height:6px; margin-left:8px; border-right:2px solid currentColor; border-bottom:2px solid currentColor; transform:translateY(-2px) rotate(45deg); }
  details.menu[open] > summary { border-color:#94A3B8; }
  .menu-panel { position:absolute; right:0; top:calc(100% + 8px); min-width:250px; background:var(--card); border:1px solid var(--line); border-radius:12px; box-shadow:var(--shadow); padding:6px; display:flex; flex-direction:column; }
  .menu-panel a, .menu-panel button.link { display:block; text-align:left; color:var(--ink); text-decoration:none; padding:9px 12px; border-radius:8px; font-weight:500; font-size:.95rem; width:100%; }
  .menu-panel a:hover, .menu-panel button.link:hover { background:var(--soft); }
  .menu-panel hr { border:0; border-top:1px solid var(--line); margin:6px 4px; }
  .menu-panel form { margin:0; }
  .head-cta { display:inline-flex; align-items:center; gap:8px; min-height:42px; padding:0 18px; border-radius:10px; background:var(--accent); color:var(--on-accent); font-weight:700; text-decoration:none; white-space:nowrap; font-size:.93rem; }
  .head-cta:hover { filter:brightness(.94); }
  .head-cta.dark { background:var(--navy); color:#fff; }
  details.navmenu { display:none; }
  @media (max-width: 1100px) { .mainnav { display:none; } details.navmenu { display:block; } }
  @media (max-width: 1320px) { .signed .mainnav { display:none; } .signed details.navmenu { display:block; } }
  @media (max-width: 640px) { .topline .tl-hide { display:none; } .site-head .container { gap:10px; } .head-cta { padding:0 12px; } .brand { font-size:1.05rem; } .brand b { display:none; } .container { padding:0 16px; } }
  /* Page */
  main { margin:0 0 72px; }
  main > .page { max-width:1200px; margin:32px auto 0; padding:0 24px; }
  @media (max-width: 640px) { main > .page { padding:0 16px; margin-top:20px; } }
  .narrow { max-width:560px; margin:0 auto; }
  .card { background:var(--card); color:var(--on-card); border:1px solid var(--line); border-radius:var(--radius); padding:24px; margin-bottom:16px; box-shadow:var(--shadow-sm); }
  a.card { display:block; text-decoration:none; color:inherit; transition:box-shadow .2s, border-color .2s; }
  a.card:hover { box-shadow:var(--shadow); border-color:#CBD5E1; }
  h1 { font-size:2.1rem; line-height:1.15; letter-spacing:-.6px; margin:0 0 12px; font-weight:800; }
  h2 { font-size:1.2rem; line-height:1.3; margin:0 0 8px; font-weight:700; letter-spacing:-.2px; }
  h3 { font-size:1.02rem; margin:0 0 6px; font-weight:700; }
  label { display:block; font-weight:600; margin:14px 0 6px; font-size:.92rem; color:#1E293B; }
  input, select, textarea { width:100%; padding:11px 14px; font-size:1rem; border:1px solid #CBD5E1; border-radius:10px; font-family:inherit; background:#fff; color:var(--ink); transition:border-color .15s, box-shadow .15s; }
  input:hover, select:hover, textarea:hover { border-color:#94A3B8; }
  input:focus, select:focus, textarea:focus { border-color:var(--navy); box-shadow:0 0 0 3px rgba(15,27,45,.12); outline:none; }
  button:focus-visible, a:focus-visible, summary:focus-visible { outline:3px solid #F2B705; outline-offset:2px; }
  input[type=checkbox], input[type=radio] { width:auto; accent-color:var(--accent); }
  .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; margin-top:16px; min-height:46px; padding:0 22px; background:var(--accent); color:var(--on-accent); border:0; border-radius:10px; font-size:.98rem; font-weight:700; cursor:pointer; text-decoration:none; font-family:inherit; box-shadow:0 1px 2px rgba(194,65,12,.25); }
  .btn:hover { filter:brightness(.94); }
  .btn.secondary { background:var(--navy); color:#fff; box-shadow:none; }
  .btn.ghost { background:transparent; color:var(--navy); border:1px solid #CBD5E1; box-shadow:none; }
  button.link { background:none; border:0; text-decoration:underline; cursor:pointer; font:inherit; padding:0; color:var(--accent); }
  .error { color:var(--danger); margin-top:8px; font-size:.92rem; }
  .status { color:var(--ok); background:#ECFDF3; border:1px solid #ABEFC6; border-radius:10px; padding:10px 14px; }
  .status.iw-flash-done { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); }
  .muted { color:var(--muted); }
  .grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(270px, 1fr)); gap:16px; }
  .ad { position:relative; display:block; text-decoration:none; color:inherit; }
  .ad img { width:100%; height:auto; display:block; border-radius:10px; }
  .sponsored { display:inline-block; font-size:.72rem; font-weight:700; letter-spacing:.3px; text-transform:uppercase; padding:2px 8px; border-radius:5px; background:var(--tint); color:#9A3412; }
  .verified { display:inline-flex; gap:4px; align-items:center; font-size:.75rem; font-weight:700; padding:2px 8px; border-radius:5px; background:#ECFDF3; color:#067647; }
  .notice { background:#FFFAEB; color:#7A2E0E; border:1px solid #FEDF89; border-radius:10px; padding:12px 16px; margin-bottom:16px; }
  .prewrap { white-space:pre-wrap; }
  table { border-collapse:collapse; }
  .page-head { margin-bottom:20px; }
  .page-head p { color:var(--muted); max-width:760px; margin:0; }
  .families { columns: 3 320px; column-gap:16px; }
  .families .card { break-inside: avoid; }
  .families ul { margin:10px 0 0; padding:0; list-style:none; }
  .families li a { display:flex; justify-content:space-between; gap:8px; padding:7px 0; color:#334155; text-decoration:none; border-top:1px solid var(--soft); font-size:.95rem; }
  .families li a::after { content:"›"; color:#94A3B8; }
  .families li a:hover { color:var(--accent); }
  .ibox { width:44px; height:44px; flex-shrink:0; border-radius:10px; background:var(--soft); color:var(--navy); display:inline-flex; align-items:center; justify-content:center; border:1px solid var(--line); }
  .ibox.accent { background:var(--tint); color:var(--accent); border-color:#FED7C3; }
  .fam-head { display:flex; gap:12px; align-items:center; }
  .fam-head h2 { margin:0; font-size:1.05rem; }
  /* Filters and result cards */
  .filters { display:grid; grid-template-columns:repeat(auto-fill, minmax(210px, 1fr)); gap:4px 14px; align-items:end; }
  .filters .f label { margin-top:6px; }
  .filters .f-check { align-self:center; padding-top:22px; } .filters .f-check label { font-weight:500; margin:0; }
  .filters .f-btn .btn { margin:0; width:100%; }
  .card-head { display:flex; gap:12px; align-items:center; margin-bottom:8px; }
  .card-head h2 { margin:0; font-size:1.05rem; }
  .grid .card h2 a, .card-head h2 a { color:var(--ink); text-decoration:none; }
  .grid .card h2 a:hover, .card-head h2 a:hover { color:var(--accent); }
  .grid .card ul { padding-left:18px; margin:8px 0 0; color:#334155; }
  .avatar { width:44px; height:44px; flex-shrink:0; border-radius:10px; color:#fff; font-weight:700; display:flex; align-items:center; justify-content:center; font-size:.95rem; letter-spacing:.5px; }
  .avatar.a0 { background:#9A3412; } .avatar.a1 { background:#1E3A8A; } .avatar.a2 { background:#065F46; } .avatar.a3 { background:#4C1D95; } .avatar.a4 { background:#0F1B2D; }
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


  /* Home */
  .hero { position:relative; background:var(--navy); color:#fff; overflow:hidden; }
  .hero::before { content:""; position:absolute; inset:0; background:
      linear-gradient(90deg, rgba(255,255,255,.045) 1px, transparent 1px) 0 0/56px 56px,
      linear-gradient(0deg, rgba(255,255,255,.045) 1px, transparent 1px) 0 0/56px 56px,
      radial-gradient(900px 420px at 85% -10%, rgba(234,88,12,.30), transparent 60%),
      radial-gradient(700px 400px at 0% 110%, rgba(59,130,246,.16), transparent 60%); pointer-events:none; }
  .hero .container { position:relative; display:grid; grid-template-columns:1.25fr .75fr; gap:48px; align-items:center; padding-top:72px; padding-bottom:80px; }
  .eyebrow { display:inline-flex; gap:8px; align-items:center; font-size:.8rem; font-weight:700; letter-spacing:.8px; text-transform:uppercase; color:#FDBA8C; background:rgba(234,88,12,.12); border:1px solid rgba(234,88,12,.35); padding:6px 12px; border-radius:999px; }
  .hero h1 { color:#fff; font-size:3.1rem; line-height:1.08; letter-spacing:-1.4px; margin:18px 0 16px; max-width:720px; }
  .hero .lead { color:#C2CBD8; font-size:1.12rem; max-width:620px; margin:0; }
  .hero-search { margin-top:30px; background:#fff; border-radius:14px; padding:8px; display:grid; grid-template-columns:1.4fr 1fr auto; gap:8px; max-width:720px; box-shadow:0 20px 50px -20px rgba(0,0,0,.55); }
  .hero-search .hs { display:flex; align-items:center; gap:10px; padding:0 12px; border-radius:10px; background:var(--soft); color:#475569; }
  .hero-search input, .hero-search select { border:0; background:transparent; padding:13px 0; box-shadow:none; }
  .hero-search input:focus, .hero-search select:focus { box-shadow:none; }
  .hero-search .hs:focus-within { box-shadow:0 0 0 2px var(--navy) inset; }
  .hero-search .btn { margin:0; min-height:50px; padding:0 26px; }
  .hero-note { margin-top:16px; color:#9AA6B8; font-size:.92rem; display:flex; gap:14px; flex-wrap:wrap; align-items:center; }
  .hero-note a { color:#fff; font-weight:600; }
  .hero-panel { background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.12); border-radius:18px; padding:8px; backdrop-filter:blur(4px); }
  .hero-panel .hp { display:flex; gap:14px; align-items:flex-start; padding:16px; border-radius:12px; }
  .hero-panel .hp + .hp { border-top:1px solid rgba(255,255,255,.08); }
  .hero-panel .ibox { background:rgba(255,255,255,.06); border-color:rgba(255,255,255,.12); color:#FDBA8C; }
  .hero-panel strong { display:block; color:#fff; font-size:1rem; }
  .hero-panel span { color:#AAB4C3; font-size:.9rem; }
  .section { padding:64px 0 0; }
  .section-head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; margin-bottom:24px; }
  .section-head h2 { font-size:1.75rem; letter-spacing:-.6px; margin:0; font-weight:800; }
  .section-head p { margin:6px 0 0; color:var(--muted); }
  .kicker { font-size:.78rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:var(--accent); margin:0 0 6px; }
  .cats { display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:14px; }
  .cat { display:flex; gap:14px; align-items:flex-start; padding:20px; background:var(--card); border:1px solid var(--line); border-radius:var(--radius); text-decoration:none; color:var(--ink); transition:border-color .2s, box-shadow .2s, transform .2s; }
  .cat:hover { border-color:#CBD5E1; box-shadow:var(--shadow); transform:translateY(-2px); }
  .cat .ibox { width:48px; height:48px; }
  .cat strong { display:block; font-size:1.02rem; }
  .cat small { display:block; color:var(--muted); font-size:.9rem; line-height:1.45; margin-top:2px; }
  .cat .go { margin-left:auto; color:#94A3B8; align-self:center; }
  .cat:hover .go { color:var(--accent); }
  .chips { display:flex; flex-wrap:wrap; gap:8px; }
  .chips a { text-decoration:none; color:#1E293B; background:var(--card); border:1px solid var(--line); padding:8px 14px; border-radius:999px; font-size:.92rem; font-weight:500; }
  .chips a:hover { border-color:var(--accent); color:var(--accent); }
  .steps { display:grid; grid-template-columns:repeat(3, 1fr); gap:16px; }
  .step { background:var(--card); border:1px solid var(--line); border-radius:var(--radius); padding:24px; }
  .step .num { font-size:.8rem; font-weight:800; color:var(--accent); letter-spacing:1px; }
  .step h3 { font-size:1.1rem; margin:8px 0 6px; }
  .step p { margin:0; color:var(--muted); }
  .split { display:grid; grid-template-columns:1fr 1fr; gap:0; background:var(--navy); color:#fff; border-radius:20px; overflow:hidden; }
  .split > div { padding:44px; }
  .split h2 { color:#fff; font-size:1.9rem; letter-spacing:-.6px; margin:0 0 10px; }
  .split p { color:#C2CBD8; margin:0 0 18px; }
  .split ul { list-style:none; padding:0; margin:0; display:grid; gap:12px; }
  .split li { display:flex; gap:10px; align-items:flex-start; color:#E2E8F0; }
  .split li .ic { color:#FDBA8C; margin-top:2px; }
  .split .side { background:var(--navy-2); border-left:1px solid rgba(255,255,255,.08); }
  .trust { display:grid; grid-template-columns:repeat(4, 1fr); gap:16px; }
  .trust .t { display:flex; gap:12px; align-items:flex-start; }
  .trust strong { display:block; }
  .trust span { color:var(--muted); font-size:.92rem; }
  @media (max-width: 980px) { .hero .container { grid-template-columns:1fr; padding-top:48px; padding-bottom:56px; } .hero-panel { display:none; } .hero h1 { font-size:2.3rem; } .steps, .trust { grid-template-columns:1fr 1fr; } .split { grid-template-columns:1fr; } .split .side { border-left:0; border-top:1px solid rgba(255,255,255,.08); } }
  @media (max-width: 640px) { .hero-search { grid-template-columns:1fr; } .hero h1 { font-size:1.95rem; letter-spacing:-.8px; } .steps, .trust { grid-template-columns:1fr; } .split > div { padding:28px; } .section { padding-top:44px; } .section-head h2 { font-size:1.4rem; } }
  /* Footer */
  .site-foot { background:var(--navy); color:#AAB4C3; }
  .site-foot .cols { display:grid; grid-template-columns:2fr 1fr 1fr; gap:32px; padding-top:48px; padding-bottom:24px; }
  .site-foot a { color:#E2E8F0; text-decoration:none; }
  .site-foot a:hover { color:#fff; text-decoration:underline; }
  .site-foot h2 { color:#fff; font-size:.85rem; letter-spacing:1px; text-transform:uppercase; margin:0 0 12px; }
  .site-foot ul { list-style:none; margin:0; padding:0; } .site-foot li { margin:8px 0; font-size:.95rem; }
  .site-foot .brand { color:#fff; } .site-foot .brand b { background:var(--orange); }
  .site-foot .fine { border-top:1px solid rgba(255,255,255,.08); padding-top:18px; padding-bottom:28px; font-size:.84rem; color:#8794A8; display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; }
  @media (max-width: 760px) { .site-foot .cols { grid-template-columns:1fr; } }
  /* Popups (public/js/iw-ui.js) */
  .iw-backdrop { position:fixed; inset:0; z-index:50; background:rgba(15,23,42,.55); display:flex; align-items:center; justify-content:center; padding:20px; opacity:0; transition:opacity .16s; }
  .iw-backdrop.iw-show { opacity:1; }
  .iw-dialog { width:100%; max-width:430px; background:#fff; border-radius:18px; padding:30px 28px 22px; text-align:center; box-shadow:0 30px 70px -20px rgba(0,0,0,.45); transform:scale(.94); transition:transform .16s; }
  .iw-show .iw-dialog { transform:scale(1); }
  .iw-icon svg { width:66px; height:66px; fill:none; stroke-width:3; stroke-linecap:round; stroke-linejoin:round; }
  .iw-success .iw-icon svg { stroke:#12B76A; } .iw-error .iw-icon svg { stroke:#F04438; } .iw-warning .iw-icon svg { stroke:#F79009; } .iw-info .iw-icon svg { stroke:#2E90FA; }
  .iw-icon svg circle:first-child { stroke-opacity:.25; }
  .iw-title { font-size:1.35rem; margin:12px 0 6px; color:var(--ink); }
  .iw-text { color:var(--muted); margin:0; white-space:pre-line; }
  .iw-actions { display:flex; gap:10px; justify-content:center; margin-top:22px; }
  .iw-btn { min-height:44px; padding:0 22px; border-radius:10px; border:0; font:inherit; font-weight:700; cursor:pointer; }
  .iw-btn-ok { background:var(--accent); color:#fff; }
  .iw-warning .iw-btn-ok { background:#B42318; }
  .iw-btn-cancel { background:var(--soft); color:var(--ink); }
  .iw-toasts { position:fixed; top:84px; right:16px; z-index:60; display:flex; flex-direction:column; gap:10px; max-width:380px; }
  .iw-toast { display:flex; gap:10px; align-items:flex-start; background:#fff; border:1px solid var(--line); border-left:4px solid #12B76A; border-radius:12px; padding:12px 12px 12px 14px; box-shadow:var(--shadow); transform:translateX(20px); opacity:0; transition:all .2s; }
  .iw-toast.iw-show { transform:none; opacity:1; }
  .iw-toast.iw-error { border-left-color:#F04438; } .iw-toast.iw-warning { border-left-color:#F79009; } .iw-toast.iw-info { border-left-color:#2E90FA; }
  .iw-toast-icon svg { width:22px; height:22px; fill:none; stroke-width:4; stroke-linecap:round; stroke:#12B76A; }
  .iw-toast.iw-error .iw-toast-icon svg { stroke:#F04438; }
  .iw-toast-icon svg circle:first-child { stroke-opacity:.25; }
  .iw-toast-text { flex:1; font-size:.95rem; color:var(--ink); }
  .iw-toast-x { background:none; border:0; font-size:1.3rem; line-height:1; cursor:pointer; color:#94A3B8; }
  @media (prefers-reduced-motion: reduce) { * { transition:none !important; } }
</style>
</head>
<body data-iw-ok="{{ __('site.ui_ok') }}" data-iw-yes="{{ __('site.ui_yes') }}" data-iw-cancel="{{ __('site.ui_cancel') }}" data-iw-sure="{{ __('site.ui_sure') }}" data-iw-sure-body="{{ __('site.ui_sure_body') }}" data-iw-error-title="{{ __('site.ui_check') }}" data-iw-close="{{ __('site.ui_close') }}">
@include('site.partials.icons')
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
<div class="topline">
  <div class="container">
    <span class="tl-hide"><svg class="ic"><use href="#i-shield"/></svg>{{ __('site.tl_checked') }}</span>
    <span class="tl-hide"><svg class="ic"><use href="#i-lock"/></svg>{{ __('site.tl_private') }}</span>
    <nav class="langs" aria-label="{{ __('site.language') }}">
      @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)
        <a href="?lang={{ $code }}" lang="{{ $code }}" @if ($loc === $code) aria-current="true" @endif>{{ $name }}</a>
      @endforeach
    </nav>
  </div>
</div>
<header class="site-head{{ $siteUser ? ' signed' : '' }}">
  <div class="container">
    <a class="brand" href="{{ route('site.home') }}" aria-label="{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}"><b>IW</b><span class="bt">IRONWORKS<i>.LK</i></span></a>
    <nav class="mainnav" aria-label="{{ __('site.nav_main') }}">
      @foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>@endforeach
    </nav>
    <div class="head-end">
      <details class="menu navmenu">
        <summary>{{ __('site.nav_menu') }}</summary>
        <div class="menu-panel">@foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach</div>
      </details>
      @if ($siteUser)
        @if ($sitePortal ?? false)<a class="head-cta dark" href="{{ route('site.portal.home') }}" id="nav-portal"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.pt_nav') }}</a>@endif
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
@if (! View::hasSection('full'))<div class="page">@endif
  @if (($site['announcement.enabled'] ?? false) && $loc3($site['announcement.text'] ?? null) !== '')
    <div class="notice" role="status">{{ $loc3($site['announcement.text']) }}</div>
  @endif
  @if ($sitePendingPolicies && ! request()->routeIs('site.policies*'))
    <div class="notice" role="status">{{ __('site.policies_banner') }} <a href="{{ route('site.policies') }}">{{ __('site.policies_review') }}</a></div>
  @endif
  @if (session('status'))<p class="status" role="status" data-iw-flash="success">{{ session('status') }}</p>@endif
  @yield('content')
@if (! View::hasSection('full'))</div>@endif
</main>
<footer class="site-foot">
  <div class="cols container">
    <div>
      <a class="brand" href="{{ route('site.home') }}"><b>IW</b><span class="bt">IRONWORKS<i>.LK</i></span></a>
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
  <div class="fine container"><span>© {{ now('Asia/Colombo')->year }} {{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}</span><span>{{ __('site.sponsored_note') }}</span></div>
</footer>
<script src="/js/iw-ui.js" nonce="{{ $cspNonce }}" defer></script>
</body>
</html>
