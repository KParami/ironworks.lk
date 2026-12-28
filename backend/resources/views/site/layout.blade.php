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
<link rel="icon" type="image/png" sizes="64x64" href="/img/brand/favicon-64.png">
<link rel="apple-touch-icon" href="/img/brand/apple-touch-icon.png">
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
  /* Header (IW-050v): search on top, a second row with the mega menu and the main sections */
  .site-head { position:sticky; top:0; z-index:30; background:#fff; border-bottom:1px solid var(--line); }
  .head-top { display:flex; gap:28px; align-items:center; min-height:76px; }
  .brand { font-family:"Anton", "Arial Narrow", Impact, sans-serif; font-size:1.75rem; line-height:1; letter-spacing:.5px; text-decoration:none; color:#111; white-space:nowrap; }
  .brand i { color:var(--orange); font-style:normal; }
  .brand-img { display:inline-flex; align-items:center; } .brand-img img { height:30px; width:auto; display:block; } /* owner's logo, IW-154 */
  .head-search { flex:1; max-width:640px; display:flex; align-items:center; gap:10px; background:var(--soft); border:1px solid transparent; border-radius:999px; padding:5px 5px 5px 18px; color:#5F6368; transition:all .15s; }
  .head-search:focus-within { background:#fff; border-color:#111; box-shadow:0 0 0 4px rgba(17,17,17,.06); }
  .head-search input { border:0; background:transparent; padding:9px 0; box-shadow:none !important; font-size:.96rem; }
  .head-search button { border:0; background:#111; color:#fff; font:inherit; font-weight:600; font-size:.9rem; border-radius:999px; padding:0 20px; min-height:40px; cursor:pointer; }
  .head-search button:hover { background:var(--accent); }
  .head-end { display:flex; gap:8px; align-items:center; margin-left:auto; }
  .lang-menu { position:relative; } .lang-menu summary { list-style:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; padding:8px 12px; border-radius:999px; border:1px solid var(--line); font-weight:600; font-size:.85rem; color:#111; background:#fff; }
  .lang-menu summary::-webkit-details-marker { display:none; } .lang-menu summary .ic { width:16px; height:16px; }
  .lang-list { position:absolute; right:0; top:calc(100% + 8px); background:#fff; border:1px solid var(--line); border-radius:14px; box-shadow:0 18px 40px -18px rgba(0,0,0,.35); padding:6px; min-width:150px; z-index:60; display:flex; flex-direction:column; }
  .lang-list a { padding:9px 12px; border-radius:10px; text-decoration:none; color:#111; font-weight:500; } .lang-list a:hover { background:var(--soft); } .lang-list a[aria-current="true"] { font-weight:700; color:var(--accent); }
  @media (max-width: 520px) { .lang-menu summary span { display:none; } .lang-menu summary { padding:9px 10px; } }
  .langs { display:flex; gap:2px; }
  .langs a { color:#5F6368; text-decoration:none; font-weight:600; font-size:.82rem; padding:5px 8px; border-radius:999px; }
  .langs a[aria-current="true"] { color:#111; background:var(--soft); }
  details.menu { position:relative; }
  details.menu > summary { list-style:none; cursor:pointer; font-weight:600; font-size:.93rem; min-height:44px; padding:0 14px 0 6px; border-radius:999px; border:1px solid var(--line); background:#fff; color:var(--ink); white-space:nowrap; display:flex; gap:8px; align-items:center; }
  details.menu > summary::-webkit-details-marker, details.mega > summary::-webkit-details-marker { display:none; }
  details.menu > summary .av { width:32px; height:32px; border-radius:50%; background:#111; color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:.85rem; }
  .menu-panel { position:absolute; right:0; top:calc(100% + 10px); min-width:270px; max-height:75vh; overflow:auto; background:#fff; border:1px solid var(--line); border-radius:16px; box-shadow:var(--shadow); padding:8px; display:flex; flex-direction:column; z-index:35; }
  .menu-panel a, .menu-panel button.link { display:flex; gap:12px; align-items:center; text-align:left; color:var(--ink); text-decoration:none; padding:9px 12px; border-radius:10px; font-weight:500; font-size:.94rem; width:100%; }
  .menu-panel a .ic, .menu-panel button.link .ic { width:19px; height:19px; color:#80868B; }
  .menu-panel a:hover, .menu-panel button.link:hover { background:var(--soft); }
  .menu-panel a:hover .ic { color:var(--accent); }
  .menu-panel hr { border:0; border-top:1px solid var(--line); margin:6px 4px; }
  .menu-panel form { margin:0; }
  .mp-h { font-size:.72rem; letter-spacing:1.2px; text-transform:uppercase; color:#80868B; padding:8px 12px 4px; }
  .head-cta { display:inline-flex; align-items:center; gap:8px; min-height:44px; padding:0 18px; border-radius:999px; background:#111; color:#fff; font-weight:600; text-decoration:none; white-space:nowrap; font-size:.93rem; }
  .head-cta:hover { background:#000; }
  .head-cta.light { background:transparent; color:#111; padding:0 12px; } .head-cta.light:hover { background:var(--soft); }
  .head-cta.accent { background:var(--orange); } .head-cta.accent:hover { background:var(--accent); }
  .head-cta .ic { width:19px; height:19px; }
  details.navmenu { display:none; }
  details.navmenu > summary { padding:0 12px; }
  .head-nav { border-top:1px solid var(--line); }
  .head-nav > .container { display:flex; gap:10px; align-items:center; min-height:54px; }
  details.mega > summary { list-style:none; cursor:pointer; display:inline-flex; gap:10px; align-items:center; background:#111; color:#fff; font-weight:600; font-size:.92rem; padding:0 16px; min-height:40px; border-radius:10px; white-space:nowrap; }
  details.mega > summary .ic { width:18px; height:18px; } details.mega > summary .dn { transition:transform .2s; }
  details.mega[open] > summary { background:var(--accent); } details.mega[open] > summary .dn { transform:rotate(180deg); }
  .mega-panel { position:absolute; left:0; right:0; top:100%; background:#fff; border-top:1px solid var(--line); border-bottom:1px solid var(--line); box-shadow:0 40px 60px -30px rgba(17,17,17,.3); max-height:calc(100vh - 140px); overflow:auto; }
  .mega-in { display:grid; grid-template-columns:1fr 300px; gap:36px; padding-top:32px; padding-bottom:36px; }
  .mega-fams { display:grid; grid-template-columns:repeat(auto-fill, minmax(230px, 1fr)); gap:28px 32px; }
  .mf-head { display:flex; gap:12px; align-items:center; text-decoration:none; color:#111; margin-bottom:10px; }
  .mf-head strong { font-size:.98rem; line-height:1.3; } .mf-head:hover strong { color:var(--accent); }
  .mega-fam ul { list-style:none; margin:0; padding:0 0 0 56px; }
  .mega-fam li a { display:block; padding:4px 0; color:#5F6368; text-decoration:none; font-size:.92rem; }
  .mega-fam li a:hover { color:#111; text-decoration:underline; }
  .mf-all { display:inline-block; margin:6px 0 0 56px; font-size:.86rem; font-weight:600; color:var(--accent); text-decoration:none; }
  .mega-promo { position:relative; display:block; border-radius:18px; overflow:hidden; aspect-ratio:4/4.2; color:#fff; text-decoration:none; isolation:isolate; }
  .mega-promo img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; z-index:-1; }
  .mega-promo::after { content:""; position:absolute; inset:0; background:linear-gradient(0deg, rgba(0,0,0,.85), rgba(0,0,0,.05) 70%); z-index:-1; }
  .mega-promo span { position:absolute; left:20px; right:20px; bottom:20px; }
  .mega-promo small { display:block; color:#FDBA8C; font-weight:600; font-size:.75rem; letter-spacing:1px; text-transform:uppercase; }
  .mega-promo strong { display:block; font-family:var(--display); font-size:1.35rem; line-height:1.2; margin:6px 0 10px; }
  .mega-promo em { font-style:normal; font-weight:600; font-size:.9rem; background:var(--orange); padding:8px 14px; border-radius:999px; display:inline-block; }
  .mega-mods { margin-top:16px; display:flex; flex-direction:column; }
  .mega-mods a { display:flex; justify-content:space-between; align-items:center; padding:10px 4px; border-bottom:1px solid var(--line); text-decoration:none; color:#111; font-weight:500; font-size:.94rem; }
  .mega-mods a .ic { width:16px; height:16px; color:#BDBDB8; } .mega-mods a:hover { color:var(--accent); }
  .mainnav { display:flex; gap:2px; flex:1; min-width:0; overflow:hidden; }
  .mainnav a { color:#3C4043; text-decoration:none; font-weight:500; font-size:.93rem; padding:8px 12px; border-radius:8px; white-space:nowrap; }
  .mainnav a:hover, .mainnav a[aria-current="page"] { color:#111; background:var(--soft); }
  .nav-post { margin-left:auto; display:inline-flex; gap:6px; align-items:center; font-weight:600; font-size:.92rem; color:var(--accent); text-decoration:none; white-space:nowrap; padding:8px 4px; }
  .nav-post .ic { width:18px; height:18px; } .nav-post:hover { color:#111; }
  .ibox.t0 { background:#FFF1E8; color:#C2410C; } .ibox.t1 { background:#EEF2FF; color:#3730A3; } .ibox.t2 { background:#FEF7E0; color:#A16207; }
  .ibox.t3 { background:#E8F7EF; color:#15803D; } .ibox.t4 { background:#F1F1EF; color:#111; } .ibox.t5 { background:#FDECEF; color:#BE123C; }
  @media (max-width: 1100px) { .langs { display:none; } .mainnav { display:none; } .mega-in { grid-template-columns:1fr; } .mega-side { display:none; } }
  @media (max-width: 860px) { .head-top { flex-wrap:wrap; gap:10px 14px; padding-top:12px; padding-bottom:12px; } .head-search { order:3; flex-basis:100%; max-width:none; }
    .head-nav { display:none; } details.navmenu { display:block; } .head-cta span, details.menu > summary .lbl { display:none; } .head-cta { padding:0 12px; } #head-sell { display:none; } }
  @media (max-width: 640px) { .brand { font-size:1.4rem; } .brand-img img { height:24px; } } @media (max-width: 520px) { .brand-img { min-width:0; flex-shrink:1; } .brand-img img { height:18px; max-width:100%; object-fit:contain; } } @media (max-width: 380px) { .brand-img img { height:15px; } } @media (max-width: 640px) { .container { padding:0 18px; } }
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



  /* Dashboards (IW-050v): customer account and My business */
  .dash { display:grid; grid-template-columns:270px 1fr; gap:28px; align-items:start; }
  .dash-side { position:sticky; top:150px; background:#fff; border:1px solid var(--line); border-radius:20px; padding:16px; }
  .dash-me { display:flex; gap:12px; align-items:center; padding:6px 6px 16px; border-bottom:1px solid var(--line); margin-bottom:8px; }
  .dash-me strong { display:block; line-height:1.25; } .dash-me small { color:var(--muted); }
  .av { width:34px; height:34px; border-radius:50%; background:#111; color:#fff; display:inline-flex; align-items:center; justify-content:center; font-weight:700; font-size:.9rem; flex-shrink:0; }
  .av.lg { width:48px; height:48px; font-size:1.15rem; background:linear-gradient(135deg, #111 40%, #EA580C); }
  .dash-nav { display:flex; flex-direction:column; gap:2px; }
  .dash-nav a { display:flex; gap:12px; align-items:center; padding:10px 12px; border-radius:12px; color:#3C4043; text-decoration:none; font-weight:500; font-size:.94rem; }
  .dash-nav a .ic { width:19px; height:19px; color:#9AA0A6; }
  .dash-nav a:hover { background:var(--soft); color:#111; } .dash-nav a[aria-current="page"] { background:#111; color:#fff; } .dash-nav a[aria-current="page"] .ic { color:var(--orange); }
  .dash-biz { margin-top:12px; display:flex; gap:10px; align-items:center; justify-content:center; padding:12px; border-radius:12px; background:var(--tint); color:#9A3412; font-weight:600; text-decoration:none; }
  .dash-biz:hover { background:var(--orange); color:#fff; }
  .dash-main { min-width:0; }
  .dash-hello, .biz-hero { position:relative; overflow:hidden; background:#0B0B0C; color:#fff; border-radius:24px; padding:32px 36px; display:flex; justify-content:space-between; gap:24px; align-items:center; flex-wrap:wrap; margin-bottom:20px; }
  .dash-hello::after, .biz-hero::after { content:""; position:absolute; right:-80px; top:-160px; width:380px; height:380px; border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.42), transparent 65%); pointer-events:none; }
  .dash-hello h1, .biz-hero h1 { color:#fff; font-size:2.1rem; margin:8px 0 6px; }
  .dash-hello p { color:rgba(255,255,255,.7); margin:0; } .dash-hello .btn { margin:0; position:relative; z-index:1; }
  .dash-stats { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px; margin-bottom:20px; }
  .dstat { display:flex; flex-direction:column; gap:6px; padding:18px; background:#fff; border:1px solid var(--line); border-radius:18px; text-decoration:none; color:#111; transition:all .15s; }
  .dstat:hover { border-color:#111; transform:translateY(-2px); box-shadow:var(--shadow); }
  .dstat strong { font-family:var(--display); font-size:2rem; line-height:1; margin-top:8px; } .dstat > span:last-child { color:var(--muted); font-size:.9rem; font-weight:500; }
  .dash-card { background:#fff; border:1px solid var(--line); border-radius:20px; padding:24px; margin-bottom:20px; }
  .dash-card h2 { font-size:1.15rem; margin-bottom:12px; }
  .dash-actions { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:10px; }
  .dash-actions a { display:flex; gap:12px; align-items:center; padding:12px; border:1px solid var(--line); border-radius:14px; text-decoration:none; color:#111; font-weight:600; font-size:.94rem; }
  .dash-actions a:hover { border-color:#111; } .dash-actions .chev { margin-left:auto; width:16px; height:16px; color:#BDBDB8; }
  .dash-two { display:grid; grid-template-columns:1fr 1fr; gap:20px; } .dash-two .dash-card { margin-bottom:20px; }
  .dash-profiles { list-style:none; padding:0; margin:0; display:flex; flex-direction:column; gap:10px; } .dash-profiles li { display:flex; gap:10px; align-items:center; font-weight:500; }
  .biz-hero { display:block; } .biz-hero .pt-head { margin:0; position:relative; z-index:1; } .biz-hero .pill { background:rgba(255,255,255,.12); color:#fff; border-color:rgba(255,255,255,.3); }
  .pt-head h1 .pill { font-family:"Inter", sans-serif; letter-spacing:0; font-size:.78rem; padding:4px 12px; vertical-align:middle; }
  .biz-sub { color:rgba(255,255,255,.7); margin:0; } .biz-btns { display:flex; gap:10px; flex-wrap:wrap; } .biz-btns .btn { margin:0; }
  .btn.ghost-w { background:transparent; color:#fff; border:1px solid rgba(255,255,255,.35); }
  .biz-kpis { position:relative; z-index:1; display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; margin:24px 0 0; }
  .biz-kpis div { background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.12); border-radius:14px; padding:14px 16px; }
  .biz-kpis dt { color:rgba(255,255,255,.65); font-size:.85rem; } .biz-kpis dd { margin:4px 0 0; font-family:var(--display); font-size:1.8rem; font-weight:800; }
  .biz-card { border-radius:20px; transition:box-shadow .2s; } .biz-card:hover { box-shadow:var(--shadow); }
  .chip { display:inline-flex; gap:6px; align-items:center; font-size:.8rem; font-weight:600; padding:4px 10px; border-radius:999px; margin:6px 0 4px; }
  .chip::before { content:""; width:7px; height:7px; border-radius:50%; background:currentColor; }
  .chip.ok { background:#ECFDF3; color:#067647; } .chip.wait { background:#FFFAEB; color:#B54708; }
  .pt-links a { border:1px solid var(--line); background:#fff; } .pt-links a:hover { border-color:var(--orange); }
  /* Inner pages (IW-050w): list header band, picture-free result cards with a big tinted icon, sign-in split */
  .lhead { position:relative; overflow:hidden; background:#0B0B0C; color:#fff; border-radius:26px; padding:40px 44px; display:grid; grid-template-columns:1.3fr .7fr; gap:32px; align-items:center; margin-bottom:22px; }
  .lhead::after { content:""; position:absolute; left:-140px; bottom:-220px; width:460px; height:460px; border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.3), transparent 65%); pointer-events:none; }
  .lhead h1 { color:#fff; font-size:2.6rem; margin:10px 0 10px; position:relative; z-index:1; }
  .lhead p:not(.eyebrow) { color:rgba(255,255,255,.72); margin:0; max-width:620px; position:relative; z-index:1; }
  .lh-ph { border-radius:18px; overflow:hidden; aspect-ratio:2/1.15; transform:rotate(1.5deg); box-shadow:0 30px 50px -20px rgba(0,0,0,.7); }
  .lh-ph img { width:100%; height:100%; object-fit:cover; }
  .lhead + .filters, .lhead ~ form.filters { border-radius:20px; box-shadow:var(--shadow); padding:20px 22px; }
  .grid { gap:16px; }
  .grid > .card { display:flex; flex-direction:column; padding:14px 14px 18px; border-radius:20px; transition:box-shadow .2s, transform .2s, border-color .2s; }
  .grid > .card:hover { box-shadow:var(--shadow); transform:translateY(-3px); border-color:#D9D9D6; }
  .grid > .card > p { margin:6px 4px; }
  .grid > .card > p strong { font-size:1.06rem; color:#111; }
  .grid > .card > label { margin:auto 4px 0; padding-top:10px; font-weight:500; font-size:.9rem; color:var(--muted); }
  .grid > .card .card-head { flex-direction:column; align-items:stretch; gap:12px; margin-bottom:6px; }
  .grid > .card .card-head .ibox { width:auto; height:118px; border-radius:14px; background:var(--soft); color:#111; }
  .grid > .card .card-head .ibox .ic { width:44px; height:44px; stroke-width:1.3; }
  .grid > .card:nth-child(6n+1) .card-head .ibox { background:#FFF1E8; color:#C2410C; } .grid > .card:nth-child(6n+2) .card-head .ibox { background:#EEF2FF; color:#3730A3; }
  .grid > .card:nth-child(6n+3) .card-head .ibox { background:#E8F7EF; color:#15803D; } .grid > .card:nth-child(6n+4) .card-head .ibox { background:#FEF7E0; color:#A16207; }
  .grid > .card:nth-child(6n+5) .card-head .ibox { background:#FDECEF; color:#BE123C; } .grid > .card:nth-child(6n+6) .card-head .ibox { background:#F1F1EF; color:#111; }
  .grid > .card .card-head h2 { font-size:1.06rem; line-height:1.3; padding:0 4px; }
  .grid > .card .card-head .avatar { width:52px; height:52px; border-radius:16px; font-size:1.05rem; }
  .grid > .card .card-head:has(.avatar) { flex-direction:row; align-items:center; padding:8px 4px 0; }
  .grid > .card ul { padding-left:22px; font-size:.93rem; }
  main nav[aria-label] ~ p > a, .pager a { font-weight:600; }
  .auth { display:grid; grid-template-columns:1fr 1fr; gap:0; max-width:1000px; margin:0 auto; background:#fff; border:1px solid var(--line); border-radius:28px; overflow:hidden; box-shadow:var(--shadow); }
  .auth-form { padding:52px 48px; }
  .auth-form h1 { font-size:2.2rem; }
  .auth-form .btn { width:100%; min-height:52px; }
  .auth-side { position:relative; background:#0B0B0C; min-height:520px; }
  .auth-side img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; opacity:.75; }
  .auth-side::after { content:""; position:absolute; inset:0; background:linear-gradient(0deg, rgba(10,10,12,.95) 10%, rgba(10,10,12,.2) 70%); }
  .as-body { position:absolute; left:36px; right:36px; bottom:36px; z-index:1; color:#fff; }
  .as-body .brand { color:#fff; font-size:2rem; margin:0 0 18px; }
  .as-body ul { list-style:none; padding:0; margin:0; display:grid; gap:12px; }
  .as-body li { display:flex; gap:10px; align-items:center; color:rgba(255,255,255,.85); }
  .as-body .ic { color:var(--orange); }
  @media (max-width: 860px) { .lhead { grid-template-columns:1fr; padding:28px 24px; } .lh-ph { display:none; } .lhead h1 { font-size:2rem; } .auth { grid-template-columns:1fr; } .auth-side { display:none; } .auth-form { padding:32px 24px; } }
  .detail { display:grid; grid-template-columns:minmax(0, 1fr) 380px; gap:22px; align-items:start; }
  .d-side { position:sticky; top:150px; display:flex; flex-direction:column; gap:16px; } .d-side .card { margin:0; }
  .d-hero { border-radius:22px; padding:30px; }
  .d-title { display:flex; gap:16px; align-items:center; margin-bottom:10px; } .d-title h1 { margin:0; font-size:2.2rem; }
  .d-title .avatar { width:64px; height:64px; border-radius:18px; font-size:1.3rem; }
  .d-thumb { height:220px; border-radius:16px; background:var(--tint); color:var(--accent); display:flex; align-items:center; justify-content:center; margin-bottom:22px; }
  .d-thumb .ic { width:72px; height:72px; stroke-width:1.1; }
  .d-photo { position:relative; overflow:hidden; height:300px; background:#111; } .d-photo img { width:100%; height:100%; object-fit:cover; display:block; }
  .d-photo .sample { position:absolute; right:12px; bottom:12px; font-size:.72rem; font-weight:600; color:#fff; background:rgba(0,0,0,.55); padding:3px 10px; border-radius:6px; }
  .d-cta { background:#0B0B0C; color:#fff; border-color:#0B0B0C; border-radius:22px; } .d-cta h2 { color:#fff; } .d-cta p { color:rgba(255,255,255,.75); }
  .d-cta .btn { background:var(--orange); width:100%; } .d-cta .btn:hover { background:var(--accent); }
  .d-side .card form .btn { width:100%; }
  @media (max-width: 960px) { .detail { grid-template-columns:1fr; } .d-side { position:static; } .d-thumb { height:150px; } }
  /* Visitors' front page (IW-050x) */
  .guestnav { display:flex; gap:4px; flex:1; } .guestnav a { color:#3C4043; text-decoration:none; font-weight:500; font-size:.95rem; padding:8px 12px; border-radius:999px; white-space:nowrap; }
  .guestnav a:hover, .guestnav a[aria-current="page"] { background:var(--soft); color:#111; }
  @media (max-width: 1100px) { .guestnav { display:none; } }
  .lp-hero { background:#0B0B0C; color:#fff; position:relative; overflow:hidden; }
  .lp-hero::before { content:""; position:absolute; width:760px; height:760px; right:-200px; top:-260px; border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.3), transparent 62%); }
  .lp-hero-in { position:relative; display:grid; grid-template-columns:1.15fr .85fr; gap:48px; align-items:center; padding-top:64px; padding-bottom:64px; }
  .lp-hero h1 { color:#fff; font-size:3.6rem; line-height:1.03; letter-spacing:-2px; margin:18px 0 16px; }
  .lp-hero .lead { color:rgba(255,255,255,.72); font-size:1.15rem; max-width:560px; margin:0; }
  .lp-btns { display:flex; gap:12px; flex-wrap:wrap; margin-top:28px; } .lp-btns .btn { margin:0; min-height:52px; padding:0 28px; }
  .lp-btns .btn.accent { background:var(--orange); } .lp-btns .btn.accent:hover { background:var(--accent); }
  .stores { display:flex; gap:12px; flex-wrap:wrap; margin-top:24px; }
  .lp-hero .hero-search { max-width:620px; } .lp-hero .lp-btns { margin-top:24px; }
  .cta .store { color:#fff; border-color:rgba(255,255,255,.25); }
  .store { display:inline-flex; gap:10px; align-items:center; border:1px solid rgba(255,255,255,.25); border-radius:14px; padding:8px 16px 8px 12px; color:#fff; }
  .store .ic { width:26px; height:26px; } .store small { display:block; font-size:.7rem; color:rgba(255,255,255,.6); text-transform:uppercase; letter-spacing:.6px; } .store strong { display:block; font-size:1rem; line-height:1.2; }
  .phone { justify-self:center; width:300px; height:610px; border-radius:46px; background:#1A1A1C; padding:12px; box-shadow:0 50px 80px -30px rgba(0,0,0,.8), inset 0 0 0 2px #333; transform:rotate(-3deg); }
  .ph-screen { width:100%; height:100%; border-radius:36px; background:#fff; overflow:hidden; color:#111; display:flex; flex-direction:column; position:relative; }
  .ph-top { background:#0B0B0C; color:#fff; padding:26px 16px 50px; display:flex; justify-content:space-between; align-items:center; }
  .ph-top b { font-family:"Anton", Impact, sans-serif; font-weight:400; font-size:1.15rem; letter-spacing:.4px; } .ph-top i { color:var(--orange); font-style:normal; }
  .ph-bell { width:26px; height:26px; border-radius:50%; background:rgba(255,255,255,.15); }
  .ph-search { margin:-36px 12px 0; background:#fff; border-radius:14px; padding:10px 12px; display:flex; gap:8px; align-items:center; font-size:.72rem; color:#80868B; box-shadow:0 8px 20px -8px rgba(0,0,0,.3); white-space:nowrap; overflow:hidden; }
  .ph-search .ic { width:15px; height:15px; }
  .ph-ad { position:relative; margin:12px 12px 0; height:96px; border-radius:16px; overflow:hidden; }
  .ph-ad img { width:100%; height:100%; object-fit:cover; } .ph-ad::after { content:""; position:absolute; inset:0; background:linear-gradient(90deg, rgba(0,0,0,.85), transparent 75%); }
  .ph-ad span { position:absolute; left:12px; top:14px; z-index:1; color:#fff; max-width:65%; } .ph-ad em { font-style:normal; font-size:.55rem; border:1px solid rgba(255,255,255,.5); border-radius:5px; padding:1px 5px; }
  .ph-ad strong { display:block; font-size:.9rem; line-height:1.15; margin-top:6px; font-family:var(--display); }
  .ph-grid { display:grid; grid-template-columns:repeat(4, 1fr); gap:10px 4px; padding:14px 10px 6px; }
  .ph-grid span { display:flex; flex-direction:column; align-items:center; gap:5px; font-size:.54rem; font-weight:600; text-align:center; line-height:1.15; min-height:3.6em; overflow-wrap:anywhere; }
  .ph-grid .appic { width:40px; height:40px; border-radius:13px; } .ph-grid .appic .ic { width:19px; height:19px; }
  .ph-tiles { display:grid; grid-template-columns:1fr 1fr; gap:8px; padding:6px 12px; } .ph-tiles img { height:70px; width:100%; object-fit:cover; border-radius:12px; }
  .ph-nav { margin-top:auto; border-top:1px solid var(--line); display:flex; justify-content:space-around; align-items:center; padding:10px 0 14px; }
  .ph-nav span { width:18px; height:18px; border-radius:6px; background:#E8E8E6; } .ph-nav .on { background:var(--orange); }
  .ph-nav .plus { width:34px; height:34px; border-radius:12px; background:var(--orange); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; }
  .appic { display:inline-flex; align-items:center; justify-content:center; color:#fff; width:56px; height:56px; border-radius:18px; flex-shrink:0; box-shadow:0 10px 20px -10px rgba(0,0,0,.45); }
  .appic.lg { width:72px; height:72px; border-radius:22px; } .appic .ic { width:28px; height:28px; stroke-width:1.8; } .appic.lg .ic { width:34px; height:34px; }
  .appic.g0 { background:linear-gradient(145deg, #FF8A3D, #C2410C); } .appic.g1 { background:linear-gradient(145deg, #6366F1, #3730A3); }
  .appic.g2 { background:linear-gradient(145deg, #34D399, #047857); } .appic.g3 { background:linear-gradient(145deg, #FBBF24, #B45309); }
  .appic.g4 { background:linear-gradient(145deg, #F472B6, #BE185D); } .appic.g5 { background:linear-gradient(145deg, #60A5FA, #1D4ED8); }
  .appic.g6 { background:linear-gradient(145deg, #A78BFA, #6D28D9); } .appic.g7 { background:linear-gradient(145deg, #3F3F46, #0B0B0C); }
  .apps { display:grid; grid-template-columns:repeat(4, 1fr); gap:16px; }
  .app { display:flex; flex-direction:column; align-items:flex-start; gap:10px; padding:22px; border:1px solid var(--line); border-radius:22px; text-decoration:none; color:#111; transition:all .2s; background:#fff; }
  .app:hover { border-color:#111; transform:translateY(-3px); box-shadow:var(--shadow); }
  .app strong { font-family:var(--display); font-size:1.15rem; margin-top:6px; } .app small { color:var(--muted); font-size:.9rem; line-height:1.4; }
  @media (max-width: 1000px) { .lp-hero-in { grid-template-columns:1fr; } .phone { display:none; } .apps { grid-template-columns:repeat(2, 1fr); } .lp-hero h1 { font-size:2.6rem; } }
  @media (max-width: 520px) { .apps { grid-template-columns:1fr 1fr; gap:10px; } .app { padding:16px; } .appic.lg { width:56px; height:56px; } .app small { display:none; } .lp-hero h1 { font-size:2.1rem; } }
  /* Sample pictures on result cards (IW-050x) */
  .cphoto { position:relative; display:block; aspect-ratio:2/1.15; border-radius:14px; overflow:hidden; margin-bottom:10px; background:var(--soft); }
  .cphoto img { width:100%; height:100%; object-fit:cover; transition:transform .5s; } .grid > .card:hover .cphoto img { transform:scale(1.05); }
  .cphoto .sample { position:absolute; left:8px; bottom:8px; font-size:.68rem; font-weight:600; color:#fff; background:rgba(0,0,0,.55); padding:2px 8px; border-radius:6px; }
  .grid > .card .card-head:has(.avatar) { padding-top:0; }
  /* Signed-in pages (IW-050y): lists of the person's own things and the business pages */
  .mine > h1:first-child, .mine > h1, .biz-page > h1 { font-size:2rem; margin-bottom:14px; }
  .mine > .card, .biz-page > .card, .mine section.card, .biz-page section.card { border-radius:18px; padding:20px 22px; }
  .mine > .card:has(h2 a), .biz-page > .card:has(h2 a), .biz-page > .card:has(strong) { transition:border-color .15s, box-shadow .15s; }
  .mine > .card:has(h2 a):hover, .biz-page > .card:has(h2 a):hover { border-color:#111; box-shadow:var(--shadow-sm); }
  .mine > .card h2, .biz-page > .card h2 { font-size:1.1rem; margin-bottom:4px; } .mine > .card h2 a, .biz-page > .card h2 a { text-decoration:none; color:#111; }
  .mine > .card h2 a:hover, .biz-page > .card h2 a:hover { color:var(--accent); }
  .mine > .card p, .biz-page > .card p { margin:4px 0; }
  .mine > p > a.btn:first-child, .mine > p > .btn { margin-top:0; }
  .mine > p:has(> a:only-child):first-child a, .biz-page > p:has(> a:only-child):first-child a { font-weight:600; text-decoration:none; color:var(--muted); }
  .mine form:not(.inline) , .biz-page form.card { max-width:none; }
  .bz-nav { display:flex; gap:6px; align-items:center; overflow-x:auto; background:#fff; border:1px solid var(--line); border-radius:16px; padding:6px; margin-bottom:22px; scrollbar-width:none; }
  .bz-nav a { flex-shrink:0; padding:9px 16px; border-radius:11px; text-decoration:none; color:#3C4043; font-weight:600; font-size:.92rem; white-space:nowrap; }
  .bz-nav a:first-child { color:var(--muted); background:var(--soft); }
  .bz-nav a:hover { background:var(--soft); color:#111; } .bz-nav a[aria-current="page"] { background:#111; color:#fff; }
  .biz-page .pill, .mine .pill { border-radius:999px; }
  .biz-page > .card .pill:first-of-type { margin-top:4px; }
  .mine .page-head, .biz-page .page-head { margin-bottom:18px; }
  /* IW-050z: mega menu frame, result cards, services directory, how it works, why us, ad rail controls */
  .head-nav { position:relative; } .head-nav > .container { position:static; }
  .mega-panel { left:0; right:0; width:100%; box-sizing:border-box; }
  .mega-in { grid-template-columns:minmax(0, 1fr) 280px; gap:32px; }
  .mega-fams { grid-template-columns:repeat(3, minmax(0, 1fr)); gap:26px 28px; }
  .mega-fam { min-width:0; padding:14px; border-radius:16px; transition:background .15s; } .mega-fam:hover { background:#FAFAF8; }
  .mega-fam ul { padding-left:56px; } .mf-all { margin-left:56px; }
  .mega-fam li a { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .mega-promo { aspect-ratio:auto; height:250px; }
  @media (max-width: 1240px) { .mega-in { grid-template-columns:minmax(0, 1fr); } .mega-side { display:none; } }
  @media (max-width: 1000px) { .mega-fams { grid-template-columns:repeat(2, minmax(0, 1fr)); } }

  .grid > .card.lcard { padding:0; overflow:hidden; gap:0; }
  .lcard .cphoto { border-radius:0; margin:0; aspect-ratio:16/10; }
  .cphoto .ctag { position:absolute; left:12px; top:12px; background:#fff; color:#111; font-size:.75rem; font-weight:600; padding:4px 10px; border-radius:999px; box-shadow:0 4px 10px -4px rgba(0,0,0,.4); max-width:calc(100% - 24px); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .cphoto .sample { left:auto; right:10px; bottom:10px; }
  .lc-body { padding:16px 18px 18px; display:flex; flex-direction:column; gap:7px; flex:1; }
  .lcard h2 { font-size:1.08rem; line-height:1.3; margin:0 0 2px; } .lcard h2 a { color:#111; text-decoration:none; } .lcard h2 a:hover { color:var(--accent); }
  .grid > .card.lcard > .lc-body > p { margin:0; }
  .lc-meta { display:flex; gap:8px; align-items:flex-start; color:var(--muted); font-size:.9rem; line-height:1.4; }
  .lc-meta .ic { width:16px; height:16px; flex-shrink:0; margin-top:2px; color:#9AA0A6; } .lc-meta .star { color:#E3A008; }
  .vchip { display:inline-block; color:#067647; font-weight:600; font-size:.78rem; margin-left:4px; }
  .lc-chips { display:flex; gap:6px; } .lc-chips .chip { margin:0; }
  .lc-foot { margin-top:auto; padding-top:12px; border-top:1px solid var(--soft); display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; }
  .lc-foot strong { font-family:var(--display); font-size:1.12rem; color:#111; } .lc-foot small { font-family:"Inter", sans-serif; font-weight:500; font-size:.82rem; color:var(--muted); }
  .lc-foot .chip { margin:0; }
  .grid > .card.lcard label.lc-cmp { margin:0; padding:0; font-size:.86rem; }
  .lc-who { display:flex; gap:12px; align-items:center; } .lc-who .avatar { width:46px; height:46px; border-radius:14px; flex-shrink:0; } .lc-who .verified { font-size:.8rem; }
  .lc-list { list-style:none; padding:0 !important; margin:4px 0 0; } .lc-list li { display:flex; justify-content:space-between; gap:10px; padding:7px 0; border-top:1px solid var(--soft); font-size:.9rem; } .lc-list strong { white-space:nowrap; font-size:.86rem; }

  .svc-hero { position:relative; overflow:hidden; background:#0B0B0C; color:#fff; border-radius:28px; padding:44px; display:grid; grid-template-columns:1fr 1fr; gap:36px; align-items:center; margin-bottom:28px; }
  .svc-hero::after { content:""; position:absolute; right:-160px; top:-200px; width:520px; height:520px; border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.32), transparent 65%); pointer-events:none; }
  .svc-hero > * { position:relative; z-index:1; }
  .svc-hero h1 { color:#fff; font-size:2.8rem; margin:10px 0; } .svc-hero p { color:rgba(255,255,255,.72); margin:0; }
  .svc-search { margin-top:22px; display:flex; align-items:center; gap:10px; background:#fff; border-radius:999px; padding:6px 6px 6px 18px; color:#5F6368; }
  .svc-search input { border:0; padding:10px 0; box-shadow:none !important; background:transparent; }
  .svc-search button { border:0; background:var(--orange); color:#fff; font:inherit; font-weight:600; border-radius:999px; padding:0 22px; min-height:44px; cursor:pointer; }
  .svc-jump { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
  .svc-jump a { display:flex; gap:10px; align-items:center; padding:10px 12px; border-radius:14px; background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.1); color:#fff; text-decoration:none; font-weight:600; font-size:.88rem; line-height:1.25; }
  .svc-jump a:hover { background:rgba(255,255,255,.14); } .svc-jump small { display:block; color:rgba(255,255,255,.55); font-weight:500; font-size:.76rem; margin-top:2px; }
  .svc-jump .ibox { width:36px; height:36px; border-radius:11px; flex-shrink:0; } .svc-jump .ibox .ic { width:18px; height:18px; }
  .svc-fam { display:grid; grid-template-columns:330px 1fr; gap:0; background:#fff; border:1px solid var(--line); border-radius:24px; overflow:hidden; margin-bottom:20px; scroll-margin-top:150px; }
  .svc-side { position:relative; min-height:260px; background:#0B0B0C; color:#fff; isolation:isolate; }
  .svc-side img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; z-index:-1; }
  .svc-side::after { content:""; position:absolute; inset:0; background:linear-gradient(0deg, rgba(10,10,12,.92) 15%, rgba(10,10,12,.35)); z-index:-1; }
  .svc-side.plain::after { background:radial-gradient(circle at 80% 0%, rgba(234,88,12,.35), transparent 60%); }
  .svc-side-in { position:absolute; left:24px; right:24px; bottom:24px; }
  .svc-side h2 { color:#fff; font-size:1.35rem; line-height:1.2; margin:14px 0 4px; } .svc-side p { color:rgba(255,255,255,.7); margin:0 0 14px; font-size:.9rem; }
  .svc-side .btn { margin:0; background:#fff; color:#111; min-height:42px; padding:0 18px; } .svc-side .btn:hover { background:var(--orange); color:#fff; }
  .svc-side .appic { width:52px; height:52px; border-radius:16px; } .svc-side .appic .ic { width:26px; height:26px; }
  .svc-chips { list-style:none; margin:0; padding:22px; display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:8px; align-content:start; }
  .svc-chips a { display:flex; justify-content:space-between; align-items:center; gap:8px; padding:11px 14px; border:1px solid var(--line); border-radius:12px; color:#202124; text-decoration:none; font-size:.92rem; font-weight:500; line-height:1.3; transition:all .15s; height:100%; box-sizing:border-box; }
  .svc-chips a .ic { width:15px; height:15px; color:#BDBDB8; flex-shrink:0; } .svc-chips a:hover { border-color:#111; background:#FAFAF8; } .svc-chips a:hover .ic { color:var(--orange); }
  .svc-cta { margin-top:40px; }
  @media (max-width: 900px) { .svc-hero { grid-template-columns:1fr; padding:28px 22px; } .svc-hero h1 { font-size:2.1rem; } .svc-fam { grid-template-columns:1fr; } .svc-side { min-height:200px; } }
  @media (max-width: 520px) { .svc-jump { grid-template-columns:1fr; } .svc-chips { grid-template-columns:1fr; padding:16px; } }

  .how3 { margin-top:88px; background:#0B0B0C; color:#fff; border-radius:32px; padding:60px 56px; text-align:center; position:relative; overflow:hidden; }
  .how3::before { content:""; position:absolute; left:50%; top:-260px; width:640px; height:640px; transform:translateX(-50%); border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.25), transparent 65%); pointer-events:none; }
  .how3 > * { position:relative; } .how3 .kicker { justify-content:center; color:#FDBA8C; }
  .how3 h2 { color:#fff; font-size:2.4rem; letter-spacing:-1px; margin:0 0 40px; }
  .how3-steps { list-style:none; padding:0; margin:0 0 36px; display:grid; grid-template-columns:repeat(3, 1fr); gap:28px; position:relative; }
  .how3-steps::before { content:""; position:absolute; top:34px; left:16%; right:16%; border-top:2px dashed rgba(255,255,255,.18); }
  .how3-steps li { position:relative; display:flex; flex-direction:column; align-items:center; }
  .how3-steps .i { width:68px; height:68px; border-radius:22px; background:var(--orange); display:flex; align-items:center; justify-content:center; box-shadow:0 0 0 8px #0B0B0C; }
  .how3-steps .i .ic { width:30px; height:30px; color:#fff; }
  .how3-steps .n { font-family:var(--display); font-size:.85rem; font-weight:800; color:#FDBA8C; letter-spacing:1px; margin-bottom:10px; order:-1; }
  .how3-steps h3 { color:#fff; font-family:var(--display); font-size:1.2rem; margin:18px 0 8px; }
  .how3-steps p { color:rgba(255,255,255,.65); margin:0; max-width:280px; font-size:.95rem; }
  .how3 .btn { margin:0; background:var(--orange); } .how3 .btn:hover { background:var(--accent); }
  .why { margin-top:72px; }
  .why-title { text-align:center; font-size:1.9rem; letter-spacing:-.6px; margin:0 0 28px; }
  .why-grid { display:grid; grid-template-columns:repeat(4, 1fr); gap:16px; }
  .why .w { display:flex; flex-direction:column; gap:8px; padding:26px 22px; border:1px solid var(--line); border-radius:22px; background:#fff; transition:all .2s; }
  .why .w:hover { border-color:#111; transform:translateY(-3px); box-shadow:var(--shadow); }
  .why .wi { width:50px; height:50px; border-radius:16px; background:#111; color:#fff; display:flex; align-items:center; justify-content:center; margin-bottom:8px; }
  .why .w:nth-child(1) .wi { background:linear-gradient(145deg, #FF8A3D, #C2410C); } .why .w:nth-child(2) .wi { background:linear-gradient(145deg, #34D399, #047857); }
  .why .w:nth-child(3) .wi { background:linear-gradient(145deg, #6366F1, #3730A3); } .why .w:nth-child(4) .wi { background:linear-gradient(145deg, #FBBF24, #B45309); }
  .why .w strong { font-family:var(--display); font-size:1.08rem; } .why .w > span:last-child { color:var(--muted); font-size:.93rem; line-height:1.5; }
  @media (max-width: 900px) { .how3 { padding:40px 22px; border-radius:24px; } .how3-steps { grid-template-columns:1fr; gap:34px; } .how3-steps::before { display:none; } .how3 h2 { font-size:1.9rem; } .why-grid { grid-template-columns:1fr 1fr; } }
  @media (max-width: 520px) { .why-grid { grid-template-columns:1fr; } }

  .adrail-track { scroll-behavior:smooth; scrollbar-width:none; } .adrail-track::-webkit-scrollbar { display:none; }
  .adrail-ctl { display:none; justify-content:center; align-items:center; gap:14px; margin-top:12px; }
  .adrail.js .adrail-ctl { display:flex; }
  .adrail-ctl button { width:36px; height:36px; border-radius:50%; border:1px solid var(--line); background:#fff; font-size:1.2rem; line-height:1; cursor:pointer; color:#111; }
  .adrail-ctl button:hover { border-color:#111; }
  .ad-dots { display:flex; gap:6px; } .ad-dots i { width:8px; height:8px; border-radius:4px; background:#D9D9D6; transition:all .2s; } .ad-dots i.on { width:24px; background:var(--accent); }
  @media (prefers-reduced-motion: reduce) { .adrail-track { scroll-behavior:auto; } }
  .lang-btns { display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; margin-bottom:10px; }
  .lang-btns a { display:flex; flex-direction:column; align-items:center; gap:4px; padding:16px 10px; border:1.5px solid var(--line); border-radius:16px; text-decoration:none; color:#111; font-weight:600; }
  .lang-btns a:hover { border-color:#111; } .lang-btns a[aria-current="true"] { border-color:var(--accent); background:var(--tint); color:#9A3412; }
  .lang-btns .lb-short { font-family:var(--display); font-size:1.4rem; }
  /* Services page */
  .fam-jump { display:flex; gap:8px; flex-wrap:wrap; margin:-8px 0 28px; }
  .fam-jump a { display:inline-flex; gap:8px; align-items:center; padding:8px 14px; border:1px solid var(--line); border-radius:999px; color:#202124; text-decoration:none; font-weight:500; font-size:.9rem; }
  .fam-jump a .ic { width:17px; height:17px; color:var(--accent); } .fam-jump a:hover { border-color:#111; }
  .fam-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(340px, 1fr)); gap:20px; }
  .fam { background:#fff; border:1px solid var(--line); border-radius:20px; overflow:hidden; scroll-margin-top:150px; }
  .fam-ph { aspect-ratio:2.4/1; overflow:hidden; } .fam-ph img { width:100%; height:100%; object-fit:cover; }
  .fam-body { padding:22px; }
  .fam .fam-head h2 { margin:0; font-size:1.08rem; }
  .fam ul { list-style:none; padding:0; margin:14px 0 0; }
  .fam li a { display:flex; justify-content:space-between; padding:8px 0; border-top:1px solid var(--soft); color:#3C4043; text-decoration:none; font-size:.94rem; }
  .fam li a::after { content:"→"; color:#BDBDB8; } .fam li a:hover { color:#111; } .fam li a:hover::after { color:var(--orange); }
  .fam-more summary { cursor:pointer; color:var(--accent); font-weight:600; font-size:.9rem; margin-top:10px; list-style:none; }
  .fam-more summary::-webkit-details-marker { display:none; } .fam-more[open] summary { display:none; }
  .dash > * { min-width:0; } /* IW-132: a long menu row must scroll inside its box, never widen the page */
  @media (max-width: 960px) { .dash { grid-template-columns:1fr; } .dash-side { position:static; } .dash-nav { flex-direction:row; overflow-x:auto; } .dash-nav a { white-space:nowrap; } .dash-group { display:none; } .dash-two { grid-template-columns:1fr; } }
  @media (max-width: 640px) { .dash-hello, .biz-hero { padding:24px; border-radius:20px; } .dash-hello h1, .biz-hero h1 { font-size:1.6rem; } .dash-stats { grid-template-columns:1fr 1fr; } .fam-grid { grid-template-columns:1fr; } }
  /* Home (IW-050v) */
  .hero2 { background:#0B0B0C; color:#fff; position:relative; overflow:hidden; }
  .hero2::before { content:""; position:absolute; width:700px; height:700px; left:-200px; top:-300px; border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.22), transparent 65%); }
  .hero2-in { position:relative; display:grid; grid-template-columns:1.05fr .95fr; gap:56px; align-items:center; padding-top:72px; padding-bottom:80px; }
  .eyebrow { display:inline-flex; gap:8px; align-items:center; font-size:.78rem; font-weight:600; letter-spacing:1.4px; text-transform:uppercase; color:#FDBA8C; }
  .hero2 h1 { color:#fff; font-size:3.7rem; line-height:1.03; letter-spacing:-2px; margin:18px 0 16px; }
  .hero2 .lead { color:rgba(255,255,255,.72); font-size:1.15rem; max-width:560px; margin:0; }
  .hero-search { margin-top:32px; background:#fff; border-radius:999px; padding:7px; display:grid; grid-template-columns:1.5fr 1fr auto; gap:6px; box-shadow:0 30px 60px -20px rgba(0,0,0,.6); }
  .hero-search .hs { display:flex; align-items:center; gap:10px; padding:0 16px; color:#5F6368; }
  .hero-search .hs + .hs { border-left:1px solid var(--line); }
  .hero-search input, .hero-search select { border:0; background:transparent; padding:13px 0; box-shadow:none !important; color:#111; }
  .hero-search .btn { margin:0; min-height:52px; padding:0 28px; background:var(--orange); }
  .hero-search .btn:hover { background:var(--accent); }
  .hero-pop { margin:18px 0 0; display:flex; flex-wrap:wrap; gap:8px; align-items:center; font-size:.88rem; color:rgba(255,255,255,.6); }
  .hero-pop a { color:#fff; text-decoration:none; border:1px solid rgba(255,255,255,.18); padding:5px 12px; border-radius:999px; }
  .hero-pop a:hover { background:#fff; color:#111; }
  .hero-note { margin-top:22px; color:rgba(255,255,255,.6); font-size:.9rem; display:flex; gap:16px; flex-wrap:wrap; align-items:center; }
  .hero-note a { color:#fff; font-weight:600; }
  .mosaic { position:relative; display:grid; grid-template-columns:1fr 1fr; grid-template-rows:200px 200px 120px; gap:14px; }
  .mosaic figure { margin:0; border-radius:22px; overflow:hidden; background:#222; }
  .mosaic img { width:100%; height:100%; object-fit:cover; }
  .mosaic .m1 { grid-row:1 / 4; } .mosaic .m2 { grid-column:2; } .mosaic .m3 { grid-column:2; grid-row:2 / 4; }
  .float { position:absolute; display:inline-flex; gap:8px; align-items:center; background:#fff; color:#111; font-weight:600; font-size:.88rem; padding:10px 16px; border-radius:999px; box-shadow:0 20px 40px -12px rgba(0,0,0,.5); }
  .float .ic { color:var(--orange); width:19px; height:19px; }
  .float.f1 { left:-22px; bottom:70px; } .float.f2 { right:18px; top:-16px; }
  .cat-strip { display:grid; grid-template-columns:repeat(8, 1fr); gap:10px; margin-top:-34px; position:relative; background:#fff; border:1px solid var(--line); border-radius:22px; padding:18px; box-shadow:var(--shadow); }
  .cs { display:flex; flex-direction:column; align-items:center; gap:10px; text-align:center; text-decoration:none; color:#202124; font-weight:600; font-size:.86rem; line-height:1.3; padding:10px 6px; border-radius:14px; transition:background .15s; }
  .cs:hover { background:var(--soft); }
  .ibox.lg { width:58px; height:58px; border-radius:18px; } .ibox.lg .ic { width:26px; height:26px; }
  .adrail { margin-top:40px; }
  .adrail-track { display:grid; grid-auto-flow:column; grid-auto-columns:100%; gap:18px; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:6px; scrollbar-width:thin; }
  .adcard { position:relative; display:block; scroll-snap-align:start; border-radius:22px; overflow:hidden; aspect-ratio:4/1.1; max-height:340px; width:100%; background:#111; color:#fff; text-decoration:none; isolation:isolate; }
  .adcard img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; z-index:-1; transition:transform .6s; }
  .adcard:hover img { transform:scale(1.04); }
  .adcard::after { content:""; position:absolute; inset:0; background:linear-gradient(90deg, rgba(10,10,12,.92) 0%, rgba(10,10,12,.6) 45%, rgba(10,10,12,0) 80%); z-index:-1; }
  .ad-body { position:absolute; left:28px; top:24px; bottom:24px; right:40%; display:flex; flex-direction:column; justify-content:center; gap:6px; }
  .adcard .sponsored { align-self:flex-start; background:rgba(255,255,255,.12); color:#fff; border:1px solid rgba(255,255,255,.35); }
  .adcard strong { font-family:var(--display); font-size:2rem; line-height:1.12; letter-spacing:-.5px; }
  .adcard small { color:rgba(255,255,255,.78); font-size:.92rem; }
  .adcard em { font-style:normal; align-self:flex-start; margin-top:8px; background:var(--orange); color:#fff; font-weight:600; font-size:.88rem; padding:8px 16px; border-radius:999px; }
  .adslot { aspect-ratio:auto; height:150px; max-height:none; margin:0 0 16px; border-radius:18px; } .adslot .ad-body { top:16px; bottom:16px; right:30%; gap:4px; } .adslot strong { font-size:1.35rem; } .adslot em { margin-top:4px; padding:6px 14px; }
  .adslot-tag { align-self:flex-start; font-size:.68rem; font-weight:800; letter-spacing:.6px; padding:3px 8px; border-radius:6px; border:1px solid rgba(255,255,255,.45); }
  @media (max-width:520px) { .adslot { height:170px; } .adslot .ad-body { right:16px; left:18px; } .adslot strong { font-size:1.15rem; } }
  .section { padding:88px 0 0; }
  .section-head { display:flex; justify-content:space-between; align-items:flex-end; gap:24px; margin-bottom:32px; }
  .section-head h2 { font-size:2.4rem; letter-spacing:-1.1px; line-height:1.08; margin:0; font-weight:800; max-width:720px; }
  .section-head p { margin:10px 0 0; color:var(--muted); font-size:1.05rem; max-width:620px; }
  .section-head a { font-weight:600; white-space:nowrap; color:var(--accent); text-decoration:none; }
  .kicker { font-size:.78rem; font-weight:600; letter-spacing:1.4px; text-transform:uppercase; color:var(--accent); margin:0 0 12px; display:flex; gap:8px; align-items:center; }
  .spec-grid { display:grid; grid-template-columns:1.3fr 1fr 1fr; grid-template-rows:240px 240px; gap:18px; }
  .spec-grid .pcard { aspect-ratio:auto; } .spec-grid .pcard.big { grid-row:1 / 3; }
  .spec-all { display:flex; flex-direction:column; justify-content:center; gap:8px; padding:26px; border-radius:20px; background:var(--soft); text-decoration:none; color:#111; position:relative; transition:background .2s; }
  .spec-all strong { font-family:var(--display); font-size:1.35rem; margin-top:8px; } .spec-all small { color:var(--muted); } .spec-all em { position:absolute; right:24px; bottom:22px; font-style:normal; font-size:1.4rem; }
  .spec-all:hover { background:#111; color:#fff; } .spec-all:hover small { color:rgba(255,255,255,.7); }
  .photo-cards { display:grid; grid-template-columns:repeat(3, 1fr); gap:18px; }
  .pcard { position:relative; display:block; border-radius:20px; overflow:hidden; aspect-ratio:4/3; color:#fff; text-decoration:none; background:#111; isolation:isolate; }
  .pcard img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; transition:transform .6s cubic-bezier(.2,.7,.2,1); z-index:-1; }
  .pcard::after { content:""; position:absolute; inset:0; background:linear-gradient(0deg, rgba(0,0,0,.8) 0%, rgba(0,0,0,.15) 55%, rgba(0,0,0,0) 100%); z-index:-1; }
  .pcard:hover img { transform:scale(1.05); }
  .pcard .pc-body { position:absolute; left:0; right:0; bottom:0; padding:22px; display:flex; justify-content:space-between; align-items:flex-end; gap:12px; }
  .pcard strong { display:block; font-family:var(--display); font-size:1.35rem; letter-spacing:-.4px; line-height:1.2; }
  .pcard small { display:block; color:rgba(255,255,255,.78); font-size:.9rem; margin-top:4px; }
  .pcard .go { width:42px; height:42px; border-radius:21px; background:#fff; color:#111; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; transition:background .2s; }
  .pcard:hover .go { background:var(--orange); color:#fff; }
  .how { background:var(--soft); border-radius:28px; padding:48px; display:grid; grid-template-columns:.8fr 1.2fr; gap:48px; align-items:start; }
  .how-head h2 { font-size:2.2rem; letter-spacing:-1px; line-height:1.1; margin:0 0 20px; font-weight:800; }
  .steps { display:grid; grid-template-columns:repeat(3, 1fr); gap:18px; }
  .step { background:#fff; border-radius:18px; padding:24px; }
  .snum { width:46px; height:46px; border-radius:14px; background:#111; color:#fff; display:inline-flex; align-items:center; justify-content:center; }
  .step h3 { font-family:var(--display); font-size:1.15rem; margin:16px 0 6px; font-weight:700; }
  .step p { margin:0; color:var(--muted); font-size:.95rem; }
  .trust2 { display:grid; grid-template-columns:repeat(4, 1fr); gap:24px; margin-top:56px; }
  .trust2 .t { display:flex; gap:12px; align-items:flex-start; }
  .trust2 strong { display:block; font-size:.95rem; } .trust2 span { color:var(--muted); font-size:.88rem; line-height:1.45; display:block; }
  .split { display:grid; grid-template-columns:1fr 1fr; gap:64px; align-items:center; }
  .split .ph { position:relative; border-radius:24px; overflow:hidden; aspect-ratio:4/4.2; }
  .split .ph img { width:100%; height:100%; object-fit:cover; }
  .ph-badge { position:absolute; left:20px; bottom:20px; display:inline-flex; gap:8px; align-items:center; background:#fff; padding:10px 16px; border-radius:999px; font-weight:600; font-size:.9rem; }
  .ph-badge .ic { color:var(--orange); }
  .split h2 { font-size:2.4rem; letter-spacing:-1.1px; line-height:1.08; margin:0 0 16px; font-weight:800; }
  .split p { color:var(--muted); font-size:1.05rem; margin:0 0 24px; }
  .split ul { list-style:none; padding:0; margin:0 0 8px; display:grid; gap:14px; }
  .split li { display:flex; gap:12px; align-items:flex-start; } .split li .ic { color:var(--orange); margin-top:2px; }
  .mods { margin-top:72px; display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; }
  .mods a { display:flex; gap:12px; align-items:center; padding:14px; border:1px solid var(--line); border-radius:16px; text-decoration:none; color:#111; font-weight:600; font-size:.95rem; transition:all .15s; }
  .mods a:hover { border-color:#111; box-shadow:var(--shadow-sm); }
  .mods .chev { margin-left:auto; width:16px; height:16px; color:#BDBDB8; }
  .cta { margin-top:72px; background:#111; color:#fff; border-radius:28px; padding:60px; display:flex; justify-content:space-between; align-items:center; gap:32px; flex-wrap:wrap; position:relative; overflow:hidden; }
  .cta::after { content:""; position:absolute; right:-120px; top:-120px; width:420px; height:420px; border-radius:50%; background:radial-gradient(circle, rgba(234,88,12,.45), transparent 65%); }
  .cta h2 { color:#fff; font-size:2.3rem; letter-spacing:-1px; line-height:1.1; margin:0 0 10px; max-width:640px; position:relative; z-index:1; }
  .cta p { color:rgba(255,255,255,.7); margin:0; max-width:560px; position:relative; z-index:1; }
  .cta .btn { position:relative; z-index:1; background:#fff; color:#111; margin:0; }
  .cta .btn:hover { background:var(--orange); color:#fff; }
  @media (max-width: 1100px) { .cat-strip { grid-template-columns:repeat(4, 1fr); } .hero2 h1 { font-size:3rem; } .how { grid-template-columns:1fr; } }
  @media (max-width: 900px) { .hero2-in { grid-template-columns:1fr; padding-top:48px; } .mosaic { grid-template-rows:150px 150px 90px; } .float.f1 { left:10px; }
    .adrail-track { grid-auto-columns:100%; } .spec-grid { grid-template-columns:1fr 1fr; grid-template-rows:200px 200px 200px; } .spec-grid .pcard.big { grid-row:auto; grid-column:1 / 3; }
    .photo-cards { grid-template-columns:1fr 1fr; } .trust2 { grid-template-columns:1fr 1fr; } .split { grid-template-columns:1fr; gap:32px; } .steps { grid-template-columns:1fr; } }
  @media (max-width: 640px) { .hero2 h1 { font-size:2.3rem; letter-spacing:-1px; } .hero-search { grid-template-columns:1fr; border-radius:20px; } .hero-search .hs + .hs { border-left:0; border-top:1px solid var(--line); }
    .hero-search .btn { border-radius:14px; } .mosaic { display:none; } .cat-strip { grid-template-columns:repeat(3, 1fr); margin-top:20px; padding:10px; } .adcard { aspect-ratio:4/2.6; } .ad-body { right:16px; left:20px; } .adcard strong { font-size:1.3rem; }
    .spec-grid, .photo-cards, .trust2 { grid-template-columns:1fr; } .spec-grid { grid-template-rows:none; grid-auto-rows:200px; } .spec-grid .pcard.big { grid-column:auto; }
    .section { padding-top:56px; } .section-head { flex-direction:column; align-items:flex-start; } .section-head h2, .split h2, .cta h2, .how-head h2 { font-size:1.8rem; } .how { padding:24px; } .cta { padding:36px 26px; border-radius:22px; } }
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
  .guest-more { margin:22px 0 8px; padding:22px 24px; border-radius:18px; background:#111; color:#fff; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; }
  .guest-more p { margin:0; font-weight:600; }
  .guest-more .btn { margin-top:0; background:var(--accent); color:var(--on-accent); }
  /* IW-132: "nothing here yet" boxes look intentional, not like a broken card */
  .mine > p.card, .biz-page > p.card, .mine section > p.card { text-align:center; padding:40px 24px; border:1.5px dashed #D6D3D1; background:#FAFAF9; color:var(--muted); font-size:.98rem; }
  .empty-cta { text-align:center; padding:40px 24px; border:1.5px dashed #D6D3D1; background:#FAFAF9; } .empty-cta p { margin:0 0 6px; } .empty-cta .btn { margin-top:14px; }
  .dash-main .bz-nav { display:none; } /* IW-130: the side menu already lists these pages */
  .dash-group { margin:14px 12px 4px; font-size:.7rem; font-weight:700; letter-spacing:1.2px; text-transform:uppercase; color:#8A8F98; }
  /* Step-by-step forms (IW-135) */
  .wz { max-width:860px; }
  .wz-head { display:flex; gap:16px; align-items:flex-start; margin-bottom:18px; } .wz-head h1 { margin:0 0 6px; font-size:2rem; } .wz-head p { margin:0; color:var(--muted); }
  .wz-ic { flex:none; width:54px; height:54px; border-radius:16px; background:var(--tint); color:var(--accent); display:flex; align-items:center; justify-content:center; } .wz-ic .ic { width:26px; height:26px; }
  .wz-steps { list-style:none; margin:0 0 18px; padding:0; display:grid; grid-template-columns:repeat(4, 1fr); gap:8px; }
  .wz-steps li { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:14px; background:#fff; border:1px solid var(--line); color:var(--muted); font-size:.88rem; font-weight:600; }
  .wz-steps b { flex:none; width:28px; height:28px; border-radius:50%; display:flex; align-items:center; justify-content:center; background:var(--soft); color:#111; font-size:.85rem; }
  .wz-steps li.on { border-color:#111; color:#111; } .wz-steps li.on b { background:#111; color:#fff; }
  .wz-steps li.done b { background:var(--accent); color:#fff; } .wz.js .wz-steps li.done { cursor:pointer; }
  .wz-form { background:#fff; border:1px solid var(--line); border-radius:22px; padding:26px 28px; }
  .wz-step { border:0; margin:0 0 8px; } .wz.js .wz-step { display:none; } .wz.js .wz-step.on { display:block; }
  .wz:not(.js) .wz-step + .wz-step { border-top:1px solid var(--line); padding-top:20px; margin-top:20px; }
  .wz-step h2 { font-size:1.35rem; margin:0 0 16px; } .wz-step h2 small { display:block; font-size:.75rem; font-weight:600; letter-spacing:1.2px; text-transform:uppercase; color:var(--accent); margin-bottom:4px; }
  .wz-step label { display:block; font-weight:600; font-size:.9rem; margin:14px 0 6px; }
  .wz-step input:not([type=checkbox]):not([type=radio]), .wz-step select, .wz-step textarea { width:100%; }
  .wz-label { font-weight:600; font-size:.9rem; margin:18px 0 8px; }
  .wz-toggles { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:16px; }
  .tgl { display:flex !important; gap:12px; align-items:flex-start; margin:0 !important; padding:14px 16px; border:1px solid var(--line); border-radius:14px; cursor:pointer; }
  .tgl:has(input:checked) { border-color:var(--accent); background:var(--tint); } .tgl input { margin-top:3px; } .tgl small { display:block; font-weight:400; color:var(--muted); margin-top:2px; }
  .wz-rows { display:flex; flex-direction:column; gap:10px; }
  .wz-row { display:grid; grid-template-columns:1fr 170px; gap:12px; align-items:end; padding:14px 16px; border:1px solid var(--line); border-radius:14px; background:#FAFAF9; }
  .wz-row label { margin-top:0 !important; } .wz.js .wz-row[data-spare] { display:none; } .wz:not(.js) .wz-add { display:none; }
  .wz-add { align-self:flex-start; margin:2px 0 0; }
  .stepper { display:flex; align-items:center; border:1px solid var(--line); border-radius:12px; overflow:hidden; background:#fff; }
  .stepper button { flex:none; width:42px; height:44px; border:0; background:var(--soft); font-size:1.2rem; cursor:pointer; } .stepper input { border:0 !important; text-align:center; min-width:0; }
  .chips { display:flex; flex-wrap:wrap; gap:8px; }
  .chip-c { display:inline-flex !important; margin:0 !important; cursor:pointer; } .chip-c input { position:absolute; opacity:0; pointer-events:none; }
  .chip-c span { padding:9px 16px; border-radius:999px; border:1px solid var(--line); font-weight:500; background:#fff; } .chip-c input:checked + span { background:#111; color:#fff; border-color:#111; } .chip-c input:focus-visible + span { outline:2px solid var(--accent); outline-offset:2px; }
  .seg { display:inline-flex; padding:4px; border-radius:14px; background:var(--soft); gap:4px; }
  .seg label { margin:0 !important; cursor:pointer; } .seg input { position:absolute; opacity:0; pointer-events:none; } .seg span { display:block; padding:9px 22px; border-radius:10px; font-weight:600; }
  .seg input:checked + span { background:#fff; box-shadow:0 2px 8px -2px rgba(0,0,0,.2); } .seg input:focus-visible + span { outline:2px solid var(--accent); }
  .grid2 { display:grid; grid-template-columns:1fr 1fr; gap:0 16px; }
  .wz-summary { display:grid; grid-template-columns:200px 1fr; gap:10px 16px; margin:12px 0 18px; padding:18px; border-radius:14px; background:#FAFAF9; border:1px solid var(--line); }
  .wz-summary dt { color:var(--muted); font-size:.88rem; } .wz-summary dd { margin:0; font-weight:600; white-space:pre-line; }
  .wz:not(.js) .wz-summary { display:none; } .note { color:var(--muted); font-size:.88rem; }
  .wz-nav { display:flex; gap:10px; justify-content:space-between; border-top:1px solid var(--line); padding-top:18px; margin-top:18px; }
  .wz-nav [data-submit] { margin-left:auto; } .wz:not(.js) [data-prev], .wz:not(.js) [data-next] { display:none; }
  .wz.js [data-submit][hidden], .wz.js [data-prev][hidden], .wz.js [data-next][hidden] { display:none; }
  .btn.light { background:#fff; color:#111; border:1px solid var(--line); }
  @media (max-width: 720px) { .wz-steps { grid-template-columns:repeat(4, 1fr); } .wz-steps span { display:none; } .wz-steps li { justify-content:center; padding:8px; }
    .wz-form { padding:20px 16px; } .wz-toggles, .grid2 { grid-template-columns:1fr; } .wz-row { grid-template-columns:1fr; } .wz-summary { grid-template-columns:1fr; gap:2px; } .wz-summary dd { margin-bottom:10px; } }
  /* Services page (IW-136) */
  .sv-hero { text-align:center; padding:52px 24px 40px; border-radius:28px; background:radial-gradient(circle at 50% -20%, rgba(234,88,12,.14), transparent 60%), #fff; border:1px solid var(--line); margin-bottom:36px; }
  .sv-hero .kicker { justify-content:center; } .sv-hero h1 { font-size:2.8rem; margin:4px 0 10px; letter-spacing:-1.2px; } .sv-sub { color:var(--muted); max-width:620px; margin:0 auto; }
  .sv-search { max-width:620px; margin:24px auto 0; display:flex; align-items:center; gap:10px; background:#fff; border:1px solid var(--line); box-shadow:0 18px 40px -24px rgba(0,0,0,.35); border-radius:999px; padding:6px 6px 6px 20px; color:#5F6368; }
  .sv-search input { flex:1; border:0 !important; box-shadow:none !important; padding:12px 0; background:transparent; min-width:0; }
  .sv-search button { border:0; background:var(--orange); color:#fff; font:inherit; font-weight:600; border-radius:999px; padding:0 26px; min-height:48px; cursor:pointer; }
  .sv-pop { margin:18px auto 0; display:flex; flex-wrap:wrap; gap:8px; justify-content:center; align-items:center; font-size:.88rem; color:var(--muted); max-width:760px; }
  .sv-pop a { color:#111; text-decoration:none; border:1px solid var(--line); background:#fff; padding:6px 13px; border-radius:999px; } .sv-pop a:hover { border-color:#111; }
  .sv-head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; margin:0 0 16px; } .sv-head h2 { margin:0; font-size:1.7rem; } .sv-head p { margin:0; color:var(--muted); }
  .sv-grid { display:grid; grid-template-columns:repeat(3, 1fr); gap:18px; margin-bottom:44px; }
  .sv-card { background:#fff; border:1px solid var(--line); border-radius:22px; overflow:hidden; display:flex; flex-direction:column; transition:box-shadow .15s, transform .15s; }
  .sv-card:hover { box-shadow:0 22px 40px -26px rgba(0,0,0,.45); transform:translateY(-2px); }
  .sv-pic { position:relative; display:block; aspect-ratio:16/9; background:#111; overflow:visible; } .sv-pic img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; display:block; }
  .sv-pic .appic { position:absolute; left:16px; bottom:-22px; width:48px; height:48px; border-radius:15px; box-shadow:0 8px 18px -6px rgba(0,0,0,.4); } .sv-pic .appic .ic { width:24px; height:24px; }
  .sv-pic .sample { position:absolute; right:10px; top:10px; font-size:.68rem; font-weight:600; color:#fff; background:rgba(0,0,0,.55); padding:2px 8px; border-radius:6px; }
  .sv-body { padding:32px 20px 18px; display:flex; flex-direction:column; flex:1; }
  .sv-body h3 { margin:0; font-size:1.12rem; line-height:1.25; } .sv-body h3 a { color:#111; text-decoration:none; } .sv-body h3 a:hover { color:var(--accent); }
  .sv-n { margin:4px 0 12px; color:var(--muted); font-size:.86rem; }
  .sv-body ul { list-style:none; margin:0 0 14px; padding:0; display:flex; flex-direction:column; gap:7px; }
  .sv-body li a { color:#3C4043; text-decoration:none; font-size:.92rem; } .sv-body li a::before { content:"•"; color:var(--orange); margin-right:8px; } .sv-body li a:hover { color:#111; text-decoration:underline; }
  .sv-all { margin-top:auto; font-weight:600; color:var(--accent); text-decoration:none; font-size:.92rem; }
  .sv-dir { display:grid; grid-template-columns:270px 1fr; gap:28px; align-items:start; }
  .sv-nav { position:sticky; top:150px; display:flex; flex-direction:column; gap:4px; background:#fff; border:1px solid var(--line); border-radius:18px; padding:10px; }
  .sv-nav a { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:12px; text-decoration:none; color:#202124; font-size:.9rem; font-weight:500; line-height:1.25; }
  .sv-nav a:hover { background:var(--soft); } .sv-nav .ic { width:18px; height:18px; color:var(--accent); flex:none; } .sv-nav span { flex:1; } .sv-nav small { color:var(--muted); font-weight:600; }
  .sv-lists { display:flex; flex-direction:column; gap:18px; min-width:0; }
  .sv-list { background:#fff; border:1px solid var(--line); border-radius:20px; padding:20px 22px; scroll-margin-top:150px; }
  .sv-list header { display:flex; align-items:center; gap:12px; margin-bottom:12px; } .sv-list h3 { margin:0; flex:1; font-size:1.15rem; }
  .sv-list header a { font-weight:600; font-size:.9rem; color:var(--accent); text-decoration:none; white-space:nowrap; }
  .sv-list ul { list-style:none; margin:0; padding:0; columns:3 220px; column-gap:22px; }
  .sv-list li { break-inside:avoid; } .sv-list li a { display:flex; justify-content:space-between; align-items:center; gap:8px; padding:10px 2px; border-bottom:1px solid #F1F1EF; color:#202124; text-decoration:none; font-size:.93rem; }
  .sv-list li a .ic { width:14px; height:14px; color:#C4C4BF; flex:none; } .sv-list li a:hover { color:var(--accent); } .sv-list li a:hover .ic { color:var(--orange); }
  @media (max-width: 1000px) { .sv-grid { grid-template-columns:1fr 1fr; } .sv-dir { grid-template-columns:1fr; } .sv-nav { position:static; flex-direction:row; overflow-x:auto; padding:8px; } .sv-nav a { white-space:nowrap; flex:none; } }
  @media (max-width: 620px) { .sv-hero { padding:34px 16px 28px; } .sv-hero h1 { font-size:2rem; } .sv-grid { grid-template-columns:1fr; } .sv-head { flex-direction:column; align-items:flex-start; } .sv-list { padding:16px; } .sv-list header a { display:none; } }
  /* Building materials shop (IW-137) */
  .mt-hero { position:relative; overflow:hidden; display:grid; grid-template-columns:1.2fr .8fr; align-items:center; background:#0B0B0C; color:#fff; border-radius:26px; margin-bottom:18px; }
  .mt-hero-in { padding:34px 36px; position:relative; z-index:1; } .mt-hero h1 { color:#fff; font-size:2.4rem; margin:0 0 8px; } .mt-hero p { color:rgba(255,255,255,.72); margin:0; max-width:520px; }
  .mt-hero img { width:100%; height:100%; max-height:300px; object-fit:cover; display:block; min-height:220px; -webkit-mask-image:linear-gradient(90deg, transparent, #000 40%); mask-image:linear-gradient(90deg, transparent, #000 40%); }
  .mt-search { margin:20px 0 0; max-width:540px; box-shadow:none; }
  .mt-chips { display:flex; gap:8px; overflow-x:auto; padding:2px 2px 10px; margin-bottom:14px; scrollbar-width:thin; }
  .mt-chips a { flex:none; display:inline-flex; align-items:center; gap:8px; padding:9px 15px; border-radius:999px; border:1px solid var(--line); background:#fff; color:#202124; text-decoration:none; font-weight:500; font-size:.9rem; white-space:nowrap; }
  .mt-chips a .ic { width:16px; height:16px; color:var(--accent); } .mt-chips a:hover { border-color:#111; } .mt-chips a[aria-current="true"] { background:#111; color:#fff; border-color:#111; } .mt-chips a[aria-current="true"] .ic { color:#FDBA8C; }
  .mt-layout { display:grid; grid-template-columns:260px 1fr; gap:24px; align-items:start; }
  .mt-side { position:sticky; top:150px; display:flex; flex-direction:column; gap:14px; }
  .mt-filters { background:#fff; border:1px solid var(--line); border-radius:18px; padding:16px 18px; } .mt-filters summary { font-weight:700; cursor:pointer; list-style:none; } .mt-filters summary::-webkit-details-marker { display:none; }
  .mt-fform label { display:block; font-weight:600; font-size:.86rem; margin:14px 0 6px; } .mt-fform select { width:100%; }
  .mt-fform .f { margin:0; } .mt-fform .f input:not([type=checkbox]), .mt-fform .f select { width:100%; } .mt-fform .f-check label { display:flex; gap:8px; align-items:center; font-weight:500; margin:12px 0 0; }
  .mt-fform .btn { width:100%; margin-top:16px; justify-content:center; } .mt-tgl { margin-top:14px !important; padding:10px 12px; }
  .mt-clear { display:block; text-align:center; margin-top:10px; font-size:.88rem; color:var(--muted); }
  .mt-rfq { background:var(--tint); border-radius:18px; padding:16px 18px; } .mt-rfq p { margin:6px 0 12px; font-size:.88rem; color:#5F4B3E; } .mt-rfq .btn { margin:0; }
  .mt-main { min-width:0; } .mt-main > .card:not(.lcard):not(.empty-cta) { margin-bottom:14px; } .mt-grid .lcard { margin:0; height:100%; } .mt-grid > * { min-width:0; } .mt-grid .lc-list li { flex-wrap:wrap; } .mt-grid .lc-list li strong { white-space:normal; } .mt-bar { display:flex; flex-wrap:wrap; gap:6px 14px; align-items:baseline; margin:2px 0 14px; } .mt-bar .muted { font-size:.88rem; }
  .mt-grid { display:grid; grid-template-columns:repeat(3, 1fr); gap:16px; }
  .pc { position:relative; display:flex; flex-direction:column; background:#fff; border:1px solid var(--line); border-radius:18px; overflow:hidden; transition:box-shadow .15s, border-color .15s; }
  .pc:hover { border-color:#D6D3D1; box-shadow:0 18px 34px -24px rgba(0,0,0,.45); } .pc:has(.pc-cmp input:checked) { border-color:var(--accent); box-shadow:0 0 0 2px var(--accent); }
  .pc-pic { position:relative; display:block; aspect-ratio:4/3; background:#111; } .pc-pic img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
  .pc-tag { position:absolute; left:10px; top:10px; background:rgba(255,255,255,.92); color:#111; font-size:.72rem; font-weight:600; padding:4px 9px; border-radius:999px; max-width:calc(100% - 20px); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .pc-pic .sample { position:absolute; left:10px; bottom:10px; font-size:.66rem; font-weight:600; color:#fff; background:rgba(0,0,0,.55); padding:2px 8px; border-radius:6px; }
  .pc-cmp { position:absolute; right:10px; top:10px; display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,.95); border-radius:999px; padding:5px 10px 5px 8px; font-size:.74rem; font-weight:600; cursor:pointer; }
  .pc-cmp input { margin:0; accent-color:var(--accent); }
  .pc-body { padding:14px 16px 16px; display:flex; flex-direction:column; gap:6px; flex:1; }
  .pc-body h2 { font-size:1rem; line-height:1.3; margin:0; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; } .pc-body h2 a { color:#111; text-decoration:none; } .pc-body h2 a:hover { color:var(--accent); }
  .pc-sup, .pc-loc { margin:0; display:flex; flex-wrap:nowrap; align-items:center; min-width:0; gap:6px; color:#5F6368; font-size:.84rem; } .pc-sup .ic, .pc-loc .ic { width:14px; height:14px; flex:none; }
  .pc-sup > span:first-of-type { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .pc-foot { margin-top:auto; padding-top:10px; display:flex; justify-content:space-between; align-items:flex-end; gap:8px; border-top:1px dashed #EAEAE7; }
  .pc-price { margin:0; } .pc-price strong { font-size:1.12rem; color:#111; } .pc-price strong.ask { font-size:.95rem; color:var(--accent); } .pc-price small { color:var(--muted); margin-left:4px; }
  .pc-stock { font-size:.75rem; font-weight:600; display:inline-flex; align-items:center; gap:5px; white-space:nowrap; } .pc-stock::before { content:""; width:7px; height:7px; border-radius:50%; background:#16A34A; }
  .pc-stock.in { color:#15803D; } .pc-stock.out { color:#9A3412; } .pc-stock.out::before { background:#EA580C; }
  .mt-cmpbar { position:sticky; bottom:16px; z-index:30; display:none; align-items:center; gap:10px; width:max-content; max-width:100%; margin:18px auto 0; background:#111; color:#fff; border-radius:999px; padding:8px 8px 8px 20px; box-shadow:0 18px 40px -16px rgba(0,0,0,.6); }
  .mt-cmpbar.on { display:flex; } .mt-cmpbar .btn { margin:0; } [data-compare]:not(.js) .mt-cmpbar { display:flex; }
  @media (max-width: 1100px) { .mt-grid { grid-template-columns:repeat(2, 1fr); } }
  @media (max-width: 900px) { .mt-hero { grid-template-columns:1fr; } .mt-hero img { display:none; } .mt-hero-in { padding:26px 22px; } .mt-hero h1 { font-size:1.9rem; }
    .mt-layout { grid-template-columns:1fr; } .mt-side { position:static; } .mt-filters:not([open]) { padding:12px 16px; } }
  @media (max-width: 520px) { .mt-grid { grid-template-columns:1fr 1fr; gap:10px; } .mt-grid:has(.lcard) { grid-template-columns:1fr; } .pc-body { padding:10px 11px 12px; } .pc-body h2 { font-size:.9rem; } .pc-loc, .pc-sup .vchip { display:none; }
    .pc-foot { flex-direction:column; align-items:flex-start; gap:4px; } .pc-price strong { font-size:.98rem; } .pc-price small { font-size:.74rem; margin-left:2px; } .pc-cmp span { display:none; } .pc-cmp { padding:6px; } .pc-tag { font-size:.66rem; } }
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
  <div class="container head-top">
    <a class="brand brand-img" href="{{ route('site.home') }}" aria-label="{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}"><img src="/img/brand/wordmark.png" alt="{{ $site['company.trading_name'] ?? 'IRONWORKS.LK' }}" width="600" height="79"></a>
    @if ($siteUser)
    <form class="head-search" method="get" action="{{ route('site.providers') }}" role="search">
      <svg class="ic"><use href="#i-search"/></svg>
      <label for="head-q" class="skip">{{ __('site.home_search_label') }}</label>
      <input id="head-q" name="q" maxlength="100" placeholder="{{ __('site.home_search_ph') }}" value="{{ request()->routeIs('site.providers') ? request('q') : '' }}">
      <button type="submit">{{ __('site.home_search_btn') }}</button>
    </form>
    @else
    {{-- Visitors get a plain website menu (IW-050x); the marketplace menu comes after sign-in. --}}
    <nav class="guestnav" aria-label="{{ __('site.nav_main') }}">
      <a href="{{ route('site.services') }}" @if (request()->routeIs('site.services')) aria-current="page" @endif>{{ __('site.services') }}</a>
      <a href="{{ route('site.home') }}#apps">{{ __('site.lp_nav_offer') }}</a>
      <a href="{{ route('site.home') }}#how">{{ __('site.home_how_title') }}</a>
      <a href="{{ route('site.home') }}#sell">{{ __('site.home_sell_kicker') }}</a>
      <a href="{{ route('site.help') }}" @if (request()->routeIs('site.help')) aria-current="page" @endif>{{ __('site.help') }}</a>
    </nav>
    @endif
    <div class="head-end">
      {{-- IW-134: one language button; the three choices open from it. --}}
      <details class="lang-menu" id="lang-menu">
        <summary aria-label="{{ __('site.language') }}"><svg class="ic"><use href="#i-globe"/></svg><span>{{ ['en' => 'EN', 'si' => 'සිං', 'ta' => 'தமி'][$loc] ?? 'EN' }}</span></summary>
        <div class="lang-list" role="list">
          @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)
            <a role="listitem" href="?lang={{ $code }}" lang="{{ $code }}" @if ($loc === $code) aria-current="true" @endif>{{ $name }}</a>
          @endforeach
        </div>
      </details>
      @if ($siteUser)
        @if ($sitePortal ?? false)<a class="head-cta dark" href="{{ route('site.portal.home') }}" id="nav-portal"><svg class="ic"><use href="#i-store"/></svg><span>{{ __('site.pt_nav') }}</span></a>@endif
        <details class="menu" id="account-menu">
          <summary><span class="av">{{ mb_strtoupper(mb_substr($siteUser->profile?->display_name ?: 'U', 0, 1)) }}</span><span class="lbl">{{ __('site.my_account') }}</span></summary>
          <div class="menu-panel">
            <a href="{{ route('site.account') }}"><svg class="ic"><use href="#i-home"/></svg>{{ __('site.my_account') }}</a>
            <a href="{{ route('site.requests.index') }}"><svg class="ic"><use href="#i-quote"/></svg>{{ __('site.my_requests') }}</a>
            @if ($siteRentals)<a href="{{ route('site.rentals.mine') }}"><svg class="ic"><use href="#i-rental"/></svg>{{ __('site.my_rentals') }}</a>@endif
            @if ($siteMaterials)<a href="{{ route('site.materials.mine') }}"><svg class="ic"><use href="#i-hardware"/></svg>{{ __('site.my_orders') }}</a>@endif
            @if ($siteMaterials)<a href="{{ route('site.rfqs.index') }}"><svg class="ic"><use href="#i-list"/></svg>{{ __('site.rfq_mine') }}</a>@endif
            @if ($siteLabour)<a href="{{ route('site.labour.mine') }}"><svg class="ic"><use href="#i-labour"/></svg>{{ __('site.lab_my') }}</a>@endif
            @if ($siteProperty)<a href="{{ route('site.property.mine') }}"><svg class="ic"><use href="#i-property"/></svg>{{ __('site.pr_my') }}</a>@endif
            @if ($siteLease)<a href="{{ route('site.property.leases') }}"><svg class="ic"><use href="#i-key"/></svg>{{ __('site.ls_my') }}</a>@endif
            @if ($siteProperty)<a href="{{ route('site.property.saved') }}"><svg class="ic"><use href="#i-heart"/></svg>{{ __('site.pr_saved') }}</a>@endif
            @if ($siteJobs)<a href="{{ route('site.jobs.mine') }}"><svg class="ic"><use href="#i-jobs"/></svg>{{ __('site.jb_my') }}</a>@endif
            @if ($siteSafety)<a href="{{ route('site.safety.blocks') }}"><svg class="ic"><use href="#i-ban"/></svg>{{ __('site.sf_blocked_accounts') }}</a>@endif
            @unless ($sitePortal ?? false)<a href="{{ route('site.portal.start') }}"><svg class="ic"><use href="#i-store"/></svg>{{ __('site.ss_title') }}</a>@endunless
            <hr>
            <form method="post" action="{{ route('site.sign-out') }}">@csrf <button class="link" type="submit"><svg class="ic"><use href="#i-signout"/></svg>{{ __('site.sign_out') }}</button></form>
          </div>
        </details>
      @else
        <a class="head-cta light" href="{{ route('site.home') }}#get-app" id="head-app"><svg class="ic"><use href="#i-phone"/></svg><span>{{ __('site.lp_get_app') }}</span></a>
        <a class="head-cta accent" href="{{ route('site.sign-in') }}" id="head-sign-in"><svg class="ic"><use href="#i-user"/></svg><span>{{ __('site.sign_in') }}</span></a>
      @endif
      <details class="menu navmenu">
        <summary aria-label="{{ __('site.nav_menu') }}"><svg class="ic"><use href="#i-list"/></svg></summary>
        <div class="menu-panel">
          <strong class="mp-h">{{ __('site.services') }}</strong>
          @foreach ($siteMega as $f)<a href="{{ route('site.providers', ['category' => $f['code']]) }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg>{{ $f['title'] }}</a>@endforeach
          <hr>@foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach
</div>
      </details>
    </div>
  </div>
  @if ($siteUser)
  <div class="head-nav">
    <div class="container">
      <details class="mega" id="mega-menu">
        <summary><svg class="ic"><use href="#i-grid"/></svg>{{ __('site.mega_all') }}<svg class="ic dn"><use href="#i-down"/></svg></summary>
        <div class="mega-panel">
          <div class="container mega-in">
            <div class="mega-fams">
              @foreach ($siteMega as $f)
                <section class="mega-fam">
                  <a class="mf-head" href="{{ route('site.providers', ['category' => $f['code']]) }}"><span class="ibox {{ \App\Support\SiteIcons::tint($f['code']) }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::family($f['code']) }}"/></svg></span><strong>{{ $f['title'] }}</strong></a>
                  <ul>@foreach ($f['children'] as $c)<li><a href="{{ route('site.providers', ['category' => $c['code']]) }}">{{ $c['title'] }}</a></li>@endforeach</ul>
                  <a class="mf-all" href="{{ route('site.services') }}#cat-{{ $f['code'] }}">{{ __('site.mega_see_all', ['n' => $f['count']]) }} →</a>
                </section>
              @endforeach
            </div>
            <aside class="mega-side">
              <a class="mega-promo" href="{{ $siteUser ? route('site.requests.create') : route('site.sign-in') }}">
                <img src="/img/site/photos/welder.jpg" alt="" width="456" height="548" loading="lazy">
                <span><small>{{ __('site.mega_promo_kicker') }}</small><strong>{{ __('site.mega_promo_title') }}</strong><em>{{ __('site.mega_promo_btn') }} →</em></span>
              </a>
              <nav class="mega-mods" aria-label="{{ __('site.nav_main') }}">
                @foreach ($navLinks as [$name, $href, $label])@if ($name !== 'site.services')<a href="{{ $href }}">{{ $label }}<svg class="ic"><use href="#i-chev"/></svg></a>@endif @endforeach
              </nav>
            </aside>
          </div>
        </div>
      </details>
      <nav class="mainnav" aria-label="{{ __('site.nav_main') }}">
        @foreach ($navLinks as [$name, $href, $label])<a href="{{ $href }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>@endforeach
      </nav>
      <a class="nav-post" href="{{ $siteUser ? route('site.requests.create') : route('site.sign-in') }}" id="nav-post"><svg class="ic"><use href="#i-plus"/></svg>{{ __('site.mega_post') }}</a>
    </div>
  </div>
  @endif
</header>
<main id="main">
@if (! View::hasSection('full'))<div class="page">@endif
  @if (($site['announcement.enabled'] ?? false) && $loc3($site['announcement.text'] ?? null) !== '')
    <div class="notice" role="status">{{ $loc3($site['announcement.text']) }}</div>
  @endif
  @if ($sitePendingPolicies && ! request()->routeIs('site.policies*'))
    <div class="notice" role="status">{{ __('site.policies_banner') }} <a href="{{ route('site.policies') }}">{{ __('site.policies_review') }}</a></div>
  @endif
  @php
    // Signed-in person's own pages get the side menu (IW-050y); business pages get the business frame.
    $dashPage = $siteUser && request()->routeIs('site.account', 'site.requests.*', 'site.rentals.mine', 'site.rentals.booking', 'site.materials.mine', 'site.materials.order',
      'site.rfqs.*', 'site.labour.mine', 'site.labour.show', 'site.labour.work', 'site.labour.create', 'site.property.mine', 'site.property.inquiry', 'site.property.saved',
      'site.property.leases', 'site.property.lease', 'site.jobs.mine', 'site.jobs.application', 'site.jobs.profile', 'site.safety.blocks', 'site.quotes.thread');
    $bizPage = $siteUser && request()->routeIs('site.biz.*', 'site.portal.home');
  @endphp
  @if (session('status'))<p class="status" role="status" data-iw-flash="success">{{ session('status') }}</p>@endif
  @if ($dashPage)
    <div class="dash">@include('site.partials.account-side')<div class="dash-main mine">@yield('content')</div></div>
  @elseif ($bizPage)
    {{-- IW-130: business pages get their own side menu, same place and look as the personal one. --}}
    <div class="dash">@include('site.partials.biz-side')<div class="dash-main biz-page">@yield('content')</div></div>
  @else
  @yield('content')
  @endif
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
