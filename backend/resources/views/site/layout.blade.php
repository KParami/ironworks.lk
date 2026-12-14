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
  /* IW-050t premium look: white space, black and white like the logo, one orange accent, big photos, Inter + Anton (served from this site). */
  @font-face { font-family:"Inter"; src:url("/fonts/Inter-Regular.woff") format("woff"); font-weight:400; font-display:swap; }
  @font-face { font-family:"Inter"; src:url("/fonts/Inter-Medium.woff") format("woff"); font-weight:500; font-display:swap; }
  @font-face { font-family:"Inter"; src:url("/fonts/Inter-SemiBold.woff") format("woff"); font-weight:600; font-display:swap; }
  @font-face { font-family:"Inter Display"; src:url("/fonts/InterDisplay-Bold.woff") format("woff"); font-weight:700; font-display:swap; }
  @font-face { font-family:"Inter Display"; src:url("/fonts/InterDisplay-ExtraBold.woff") format("woff"); font-weight:800; font-display:swap; }
  @font-face { font-family:"Anton"; src:url("/fonts/Anton-Regular.woff") format("woff"); font-weight:400; font-display:swap; }
  :root { --primary:{{ $c('primary', '#111111') }}; --on-primary:{{ $c('on_primary', '#FFFFFF') }}; --accent:{{ $c('secondary', '#C2410C') }}; --on-accent:{{ $c('on_secondary', '#FFFFFF') }};
          --bg:#FFFFFF; --ink:#111111; --card:#FFFFFF; --on-card:#111111;
          --orange:#EA580C; --muted:#5F6368; --line:#E8E8E6; --soft:#F6F6F4; --tint:#FFF4ED; --danger:#B42318; --ok:#067647;
          --radius:16px; --shadow-sm:0 1px 2px rgba(17,17,17,.04); --shadow:0 2px 6px rgba(17,17,17,.04), 0 24px 48px -24px rgba(17,17,17,.22);
          --display:"Inter Display", "Inter", "Segoe UI", system-ui, sans-serif; }
  * { box-sizing:border-box; }
  html { -webkit-text-size-adjust:100%; scroll-behavior:smooth; }
  body { margin:0; font:16px/1.65 "Inter", "Segoe UI", system-ui, -apple-system, Roboto, "Iskoola Pota", "Noto Sans Sinhala", "Nirmala UI", "Noto Sans Tamil", sans-serif; color:var(--ink); background:var(--bg); -webkit-font-smoothing:antialiased; font-feature-settings:"ss01","cv11"; }
  a { color:var(--ink); text-underline-offset:3px; }
  img { max-width:100%; display:block; }
  .sprite { position:absolute; width:0; height:0; overflow:hidden; }
  .ic { width:22px; height:22px; fill:none; stroke:currentColor; stroke-width:1.6; stroke-linecap:round; stroke-linejoin:round; flex-shrink:0; }
  .skip { position:absolute; left:-999px; top:8px; background:#fff; padding:8px 12px; border-radius:8px; z-index:40; }
  .skip:focus { left:8px; }
  .container { max-width:1240px; margin:0 auto; padding:0 28px; }
  /* Header */
  .site-head { position:sticky; top:0; z-index:30; background:rgba(255,255,255,.92); backdrop-filter:saturate(1.6) blur(14px); border-bottom:1px solid var(--line); }
  .site-head .container { display:flex; gap:28px; align-items:center; min-height:76px; }
  .brand { font-family:"Anton", "Arial Narrow", Impact, sans-serif; font-size:1.7rem; line-height:1; letter-spacing:.5px; text-decoration:none; color:#111; white-space:nowrap; }
  .brand i { color:var(--orange); font-style:normal; }
  .brand b, .brand .bt { all:unset; }
  .mainnav { display:flex; gap:4px; flex:1; min-width:0; }
  .mainnav a { color:#3C4043; text-decoration:none; font-weight:500; font-size:.95rem; padding:8px 12px; border-radius:999px; white-space:nowrap; }
  .mainnav a:hover { color:#111; background:var(--soft); }
  .mainnav a[aria-current="page"] { color:#111; background:var(--soft); }
  .head-end { display:flex; gap:10px; align-items:center; margin-left:auto; }
  .langs { display:flex; gap:2px; }
  .langs a { color:#5F6368; text-decoration:none; font-weight:600; font-size:.82rem; padding:5px 8px; border-radius:999px; }
  .langs a[aria-current="true"] { color:#111; background:var(--soft); }
  details.menu { position:relative; }
  details.menu > summary { list-style:none; cursor:pointer; font-weight:600; font-size:.93rem; padding:10px 16px; border-radius:999px; border:1px solid var(--line); background:#fff; color:var(--ink); white-space:nowrap; }
  details.menu > summary::-webkit-details-marker { display:none; }
  details.menu > summary::after { content:""; display:inline-block; width:6px; height:6px; margin-left:8px; border-right:2px solid currentColor; border-bottom:2px solid currentColor; transform:translateY(-2px) rotate(45deg); }
  .menu-panel { position:absolute; right:0; top:calc(100% + 10px); min-width:260px; background:#fff; border:1px solid var(--line); border-radius:16px; box-shadow:var(--shadow); padding:8px; display:flex; flex-direction:column; }
  .menu-panel a, .menu-panel button.link { display:block; text-align:left; color:var(--ink); text-decoration:none; padding:10px 12px; border-radius:10px; font-weight:500; font-size:.95rem; width:100%; }
  .menu-panel a:hover, .menu-panel button.link:hover { background:var(--soft); }
  .menu-panel hr { border:0; border-top:1px solid var(--line); margin:6px 4px; }
  .menu-panel form { margin:0; }
  .head-cta { display:inline-flex; align-items:center; gap:8px; min-height:44px; padding:0 20px; border-radius:999px; background:#111; color:#fff; font-weight:600; text-decoration:none; white-space:nowrap; font-size:.94rem; }
  .head-cta:hover { background:#000; }
  .head-cta.light { background:transparent; color:#111; }
  .head-cta.dark { background:#111; color:#fff; }
  details.navmenu { display:none; }
  @media (max-width: 1140px) { .mainnav { display:none; } details.navmenu { display:block; } }
  @media (max-width: 1360px) { .signed .mainnav { display:none; } .signed details.navmenu { display:block; } }
  @media (max-width: 640px) { .site-head .container { gap:8px; min-height:64px; } .head-cta { padding:0 14px; } .brand { font-size:1.35rem; } .container { padding:0 18px; } .langs { display:none; } }
  /* Page */
  main { margin:0 0 96px; }
  main > .page { max-width:1240px; margin:44px auto 0; padding:0 28px; }
  @media (max-width: 640px) { main > .page { padding:0 18px; margin-top:24px; } }
  .narrow { max-width:560px; margin:0 auto; }
  .card { background:#fff; color:var(--ink); border:1px solid var(--line); border-radius:var(--radius); padding:26px; margin-bottom:16px; }
  a.card { display:block; text-decoration:none; transition:box-shadow .2s, transform .2s; }
  a.card:hover { box-shadow:var(--shadow); transform:translateY(-2px); }
  h1 { font-family:var(--display); font-size:2.6rem; line-height:1.08; letter-spacing:-1.2px; margin:0 0 14px; font-weight:800; }
  h2 { font-family:var(--display); font-size:1.3rem; line-height:1.25; margin:0 0 8px; font-weight:700; letter-spacing:-.3px; }
  h3 { font-size:1.05rem; margin:0 0 6px; font-weight:600; }
  label { display:block; font-weight:600; margin:16px 0 6px; font-size:.9rem; color:#202124; }
  input, select, textarea { width:100%; padding:12px 16px; font-size:1rem; border:1px solid #D9D9D6; border-radius:12px; font-family:inherit; background:#fff; color:var(--ink); transition:border-color .15s, box-shadow .15s; }
  input:hover, select:hover, textarea:hover { border-color:#A8A8A4; }
  input:focus, select:focus, textarea:focus { border-color:#111; box-shadow:0 0 0 4px rgba(17,17,17,.08); outline:none; }
  button:focus-visible, a:focus-visible, summary:focus-visible { outline:3px solid #F2B705; outline-offset:2px; }
  input[type=checkbox], input[type=radio] { width:auto; accent-color:#111; }
  .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; margin-top:18px; min-height:48px; padding:0 24px; background:#111; color:#fff; border:0; border-radius:999px; font-size:.97rem; font-weight:600; cursor:pointer; text-decoration:none; font-family:inherit; }
  .btn:hover { background:#000; }
  .btn.accent { background:var(--accent); color:var(--on-accent); }
  .btn.secondary { background:var(--soft); color:#111; }
  .btn.ghost { background:transparent; color:#111; border:1px solid #D9D9D6; }
  button.link { background:none; border:0; text-decoration:underline; cursor:pointer; font:inherit; padding:0; color:var(--ink); }
  .error { color:var(--danger); margin-top:8px; font-size:.92rem; }
  .status { color:var(--ok); background:#ECFDF3; border:1px solid #ABEFC6; border-radius:12px; padding:10px 14px; }
  .status.iw-flash-done { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); }
  .muted { color:var(--muted); }
  .grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:18px; }
  .ad { position:relative; display:block; text-decoration:none; color:inherit; }
  .ad img { width:100%; height:auto; border-radius:12px; }
  .sponsored { display:inline-block; font-size:.7rem; font-weight:700; letter-spacing:.4px; text-transform:uppercase; padding:3px 8px; border-radius:6px; background:var(--tint); color:#9A3412; }
  .verified { display:inline-flex; gap:4px; align-items:center; font-size:.75rem; font-weight:600; padding:3px 9px; border-radius:999px; background:#ECFDF3; color:#067647; }
  .notice { background:#FFFAEB; color:#7A2E0E; border:1px solid #FEDF89; border-radius:12px; padding:12px 16px; margin-bottom:16px; }
  .prewrap { white-space:pre-wrap; }
  table { border-collapse:collapse; }
  .page-head { margin-bottom:28px; }
  .page-head p { color:var(--muted); max-width:760px; margin:0; font-size:1.05rem; }
  .families { columns: 3 320px; column-gap:18px; }
  .families .card { break-inside: avoid; }
  .families ul { margin:12px 0 0; padding:0; list-style:none; }
  .families li a { display:flex; justify-content:space-between; gap:8px; padding:8px 0; color:#3C4043; text-decoration:none; border-top:1px solid var(--soft); font-size:.95rem; }
  .families li a::after { content:"→"; color:#BDBDB8; }
  .families li a:hover { color:#111; } .families li a:hover::after { color:var(--orange); }
  .ibox { width:44px; height:44px; flex-shrink:0; border-radius:12px; background:var(--soft); color:#111; display:inline-flex; align-items:center; justify-content:center; }
  .ibox.accent { background:var(--tint); color:var(--accent); }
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
  .hero { position:relative; min-height:640px; display:flex; align-items:flex-end; color:#fff; background:#111 url("/img/site/hero.jpg") center/cover no-repeat; }
  .hero::before { content:""; position:absolute; inset:0; background:linear-gradient(90deg, rgba(10,10,12,.88) 0%, rgba(10,10,12,.62) 45%, rgba(10,10,12,.08) 100%), linear-gradient(0deg, rgba(10,10,12,.55) 0%, transparent 40%); }
  .hero .container { position:relative; width:100%; padding-top:120px; padding-bottom:96px; }
  .eyebrow { display:inline-flex; gap:8px; align-items:center; font-size:.78rem; font-weight:600; letter-spacing:1.4px; text-transform:uppercase; color:#FDBA8C; }
  .eyebrow::before { content:""; width:28px; height:2px; background:var(--orange); }
  .hero h1 { color:#fff; font-size:4rem; line-height:1.02; letter-spacing:-2px; margin:20px 0 18px; max-width:780px; }
  .hero .lead { color:rgba(255,255,255,.78); font-size:1.18rem; max-width:600px; margin:0; }
  .hero-search { margin-top:36px; background:#fff; border-radius:999px; padding:8px; display:grid; grid-template-columns:1.5fr 1fr auto; gap:6px; max-width:760px; box-shadow:0 30px 60px -20px rgba(0,0,0,.6); }
  .hero-search .hs { display:flex; align-items:center; gap:10px; padding:0 18px; color:#5F6368; border-radius:999px; }
  .hero-search .hs + .hs { border-left:1px solid var(--line); border-radius:0; }
  .hero-search input, .hero-search select { border:0; background:transparent; padding:14px 0; box-shadow:none; color:#111; }
  .hero-search input:focus, .hero-search select:focus { box-shadow:none; }
  .hero-search .btn { margin:0; min-height:54px; padding:0 30px; background:var(--accent); }
  .hero-note { margin-top:20px; color:rgba(255,255,255,.7); font-size:.93rem; display:flex; gap:16px; flex-wrap:wrap; align-items:center; }
  .hero-note a { color:#fff; font-weight:600; }
  .trustbar { border-bottom:1px solid var(--line); }
  .trustbar .container { display:grid; grid-template-columns:repeat(4, 1fr); gap:24px; padding-top:28px; padding-bottom:28px; }
  .trustbar .t { display:flex; gap:12px; align-items:flex-start; }
  .trustbar strong { display:block; font-size:.95rem; }
  .trustbar span { color:var(--muted); font-size:.88rem; line-height:1.45; display:block; }
  .section { padding:96px 0 0; }
  .section-head { display:flex; justify-content:space-between; align-items:flex-end; gap:24px; margin-bottom:36px; }
  .section-head h2 { font-size:2.6rem; letter-spacing:-1.2px; line-height:1.08; margin:0; font-weight:800; max-width:720px; }
  .section-head p { margin:10px 0 0; color:var(--muted); font-size:1.08rem; max-width:620px; }
  .section-head a { font-weight:600; white-space:nowrap; }
  .kicker { font-size:.78rem; font-weight:600; letter-spacing:1.4px; text-transform:uppercase; color:var(--accent); margin:0 0 12px; display:flex; gap:8px; align-items:center; }
  .kicker::before { content:""; width:20px; height:2px; background:currentColor; }
  .photo-cards { display:grid; grid-template-columns:repeat(3, 1fr); gap:20px; }
  .pcard { position:relative; display:block; border-radius:20px; overflow:hidden; aspect-ratio:4/3; color:#fff; text-decoration:none; background:#111; isolation:isolate; }
  .pcard img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; transition:transform .6s cubic-bezier(.2,.7,.2,1); z-index:-1; }
  .pcard::after { content:""; position:absolute; inset:0; background:linear-gradient(0deg, rgba(0,0,0,.78) 0%, rgba(0,0,0,.15) 55%, rgba(0,0,0,0) 100%); z-index:-1; }
  .pcard:hover img { transform:scale(1.05); }
  .pcard .pc-body { position:absolute; left:0; right:0; bottom:0; padding:24px; display:flex; justify-content:space-between; align-items:flex-end; gap:12px; }
  .pcard strong { display:block; font-family:var(--display); font-size:1.4rem; letter-spacing:-.4px; line-height:1.2; }
  .pcard small { display:block; color:rgba(255,255,255,.78); font-size:.92rem; margin-top:4px; }
  .pcard .go { width:42px; height:42px; border-radius:21px; background:#fff; color:#111; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; transition:background .2s; }
  .pcard:hover .go { background:var(--orange); color:#fff; }
  .chips { display:flex; flex-wrap:wrap; gap:10px; }
  .chips a { text-decoration:none; color:#202124; background:#fff; border:1px solid var(--line); padding:10px 18px; border-radius:999px; font-size:.94rem; font-weight:500; transition:all .15s; }
  .chips a:hover { border-color:#111; background:#111; color:#fff; }
  .steps { display:grid; grid-template-columns:repeat(3, 1fr); gap:48px; border-top:1px solid var(--line); padding-top:40px; }
  .step .num { font-family:var(--display); font-size:3.2rem; font-weight:800; color:#E8E8E6; line-height:1; letter-spacing:-2px; }
  .step h3 { font-family:var(--display); font-size:1.35rem; margin:16px 0 8px; font-weight:700; letter-spacing:-.3px; }
  .step p { margin:0; color:var(--muted); }
  .split { display:grid; grid-template-columns:1.05fr .95fr; gap:64px; align-items:center; }
  .split .ph { border-radius:24px; overflow:hidden; aspect-ratio:4/3.4; }
  .split .ph img { width:100%; height:100%; object-fit:cover; }
  .split h2 { font-size:2.6rem; letter-spacing:-1.2px; line-height:1.08; margin:0 0 16px; font-weight:800; }
  .split p { color:var(--muted); font-size:1.08rem; margin:0 0 24px; }
  .split ul { list-style:none; padding:0; margin:0 0 8px; display:grid; gap:14px; }
  .split li { display:flex; gap:12px; align-items:flex-start; }
  .split li .ic { color:var(--orange); margin-top:2px; }
  .cta { margin-top:96px; background:#111; color:#fff; border-radius:28px; padding:64px; display:flex; justify-content:space-between; align-items:center; gap:32px; flex-wrap:wrap; position:relative; overflow:hidden; }
  .cta::after { content:""; position:absolute; right:-120px; top:-120px; width:420px; height:420px; border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.45), transparent 65%); }
  .cta h2 { color:#fff; font-size:2.4rem; letter-spacing:-1px; line-height:1.1; margin:0 0 10px; max-width:640px; position:relative; z-index:1; }
  .cta p { color:rgba(255,255,255,.7); margin:0; max-width:560px; position:relative; z-index:1; }
  .cta .btn { position:relative; z-index:1; background:#fff; color:#111; margin:0; }
  .cta .btn:hover { background:var(--orange); color:#fff; }
  @media (max-width: 1000px) { .hero h1 { font-size:3rem; } .photo-cards { grid-template-columns:1fr 1fr; } .trustbar .container { grid-template-columns:1fr 1fr; } .split { grid-template-columns:1fr; gap:32px; } .steps { gap:28px; } .section-head h2, .split h2 { font-size:2.1rem; } }
  @media (max-width: 640px) { .hero { min-height:560px; } .hero .container { padding-top:80px; padding-bottom:48px; } .hero h1 { font-size:2.3rem; letter-spacing:-1px; } .hero-search { grid-template-columns:1fr; border-radius:20px; } .hero-search .hs + .hs { border-left:0; border-top:1px solid var(--line); } .hero-search .btn { border-radius:14px; } .photo-cards, .steps, .trustbar .container { grid-template-columns:1fr; } .section { padding-top:64px; } .section-head { flex-direction:column; align-items:flex-start; } .section-head h2, .split h2, .cta h2 { font-size:1.8rem; } .cta { padding:36px 28px; border-radius:22px; } }
  /* Footer */
  .site-foot { background:#0B0B0C; color:#9AA0A6; }
  .site-foot .cols { display:grid; grid-template-columns:2fr 1fr 1fr; gap:40px; padding-top:72px; padding-bottom:40px; }
  .site-foot a { color:#E8EAED; text-decoration:none; }
  .site-foot a:hover { color:#fff; text-decoration:underline; }
  .site-foot h2 { color:#fff; font-family:inherit; font-size:.8rem; letter-spacing:1.4px; text-transform:uppercase; margin:0 0 16px; font-weight:600; }
  .site-foot ul { list-style:none; margin:0; padding:0; } .site-foot li { margin:10px 0; font-size:.95rem; }
  .site-foot .brand { color:#fff; font-size:2rem; }
  .site-foot .fine { border-top:1px solid rgba(255,255,255,.08); padding-top:22px; padding-bottom:32px; font-size:.84rem; color:#80868B; display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; }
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
<header class="site-head{{ $siteUser ? ' signed' : '' }}">
  <div class="container">
    <a class="brand" href="{{ route('site.home') }}" aria-label="{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}">IRONWORKS<i>.LK</i></a>
    <nav class="mainnav" aria-label="{{ __('site.nav_main') }}">
      @foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>@endforeach
    </nav>
    <div class="head-end">
      <details class="menu navmenu">
        <summary>{{ __('site.nav_menu') }}</summary>
        <div class="menu-panel">@foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach
          <hr>@foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)<a href="?lang={{ $code }}" lang="{{ $code }}">{{ $name }}</a>@endforeach</div>
      </details>
      <nav class="langs" aria-label="{{ __('site.language') }}">
        @foreach (['en' => 'EN', 'si' => 'සිං', 'ta' => 'தமி'] as $code => $short)
          <a href="?lang={{ $code }}" lang="{{ $code }}" title="{{ ['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'][$code] }}" @if ($loc === $code) aria-current="true" @endif>{{ $short }}</a>
        @endforeach
      </nav>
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
      <a class="brand" href="{{ route('site.home') }}">IRONWORKS<i>.LK</i></a>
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
