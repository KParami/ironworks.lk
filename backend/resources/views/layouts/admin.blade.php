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
<main>
  @if (session('status'))<p class="status" role="status">{{ session('status') }}</p>@endif
  @yield('content')
</main>
</body>
</html>
