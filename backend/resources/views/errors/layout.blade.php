{{-- Error pages (IW-132): our own look instead of the framework default, in the visitor's language, no inline code. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" type="image/png" sizes="64x64" href="/img/brand/favicon-64.png">
<title>@yield('title') · IRONWORKS.LK</title>
<style nonce="{{ $cspNonce ?? '' }}">
  *{box-sizing:border-box} body{margin:0;min-height:100vh;display:flex;flex-direction:column;font-family:Inter,system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Sinhala","Noto Sans Tamil",sans-serif;color:#111;background:#F6F6F4}
  header{padding:22px 28px} .logo{font-weight:800;letter-spacing:-.5px;font-size:1.35rem;color:#111;text-decoration:none} .logo i{font-style:normal;color:#EA580C}
  main{flex:1;display:flex;align-items:center;justify-content:center;padding:24px}
  .box{background:#fff;border:1px solid #E7E5E4;border-radius:24px;padding:44px 40px;max-width:520px;width:100%;text-align:center}
  .code{display:inline-block;font-weight:800;font-size:.8rem;letter-spacing:2px;color:#EA580C;background:#FFF4EC;border-radius:999px;padding:6px 14px}
  h1{font-size:1.9rem;line-height:1.15;letter-spacing:-.8px;margin:18px 0 10px} p{color:#57534E;line-height:1.6;margin:0 0 26px}
  .btns{display:flex;gap:10px;justify-content:center;flex-wrap:wrap} .btn{display:inline-flex;align-items:center;min-height:46px;padding:0 22px;border-radius:999px;font-weight:600;text-decoration:none;background:#111;color:#fff} .btn.l{background:#fff;color:#111;border:1px solid #D6D3D1}
</style>
</head>
<body>
<header><a class="logo" href="/">IRONWORKS<i>.LK</i></a></header>
<main><div class="box" role="alert">
  <span class="code">@yield('code')</span>
  <h1>@yield('title')</h1>
  <p>@yield('message')</p>
  <div class="btns"><a class="btn" href="/">{{ __('site.err_home') }}</a>@yield('extra')</div>
</div></main>
</body>
</html>
