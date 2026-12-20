@extends('site.layout')
@section('title', __('site.materials'))
@section('content')
{{-- Building materials (IW-137, owner 2026-12-20: "building materials … තව පිලිවෙලට හොද ඩිසයින් එකක්"):
     shop layout — search and type chips on top, filters beside the results, clear product cards, a compare bar. --}}
@php
  $cur = $filters['category'] ?? '';
  $chipUrl = fn ($code) => route('site.materials.index', array_filter(array_merge($filters, ['category' => $code, 'page' => null]), fn ($v) => $v !== null && $v !== ''));
  $total = method_exists($page, 'total') ? $page->total() : count($items);
@endphp
<section class="mt-hero" aria-labelledby="mt-title">
  <div class="mt-hero-in">
    <h1 id="mt-title">{{ __('site.materials') }}</h1>
    <p>{{ __('site.materials_intro') }}</p>
    <form class="sv-search mt-search" method="get" action="{{ route('site.materials.index') }}" role="search">
      <svg class="ic"><use href="#i-search"/></svg>
      <label for="mt-q" class="skip">{{ __('site.search_words') }}</label>
      <input id="mt-q" name="q" maxlength="60" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('site.mt_search_ph') }}">
      @if ($cur !== '')<input type="hidden" name="category" value="{{ $cur }}">@endif
      <button type="submit">{{ __('site.search') }}</button>
    </form>
  </div>
  <img src="/img/site/photos/steel.jpg" alt="" width="996" height="496">
</section>

<nav class="mt-chips" aria-label="{{ __('site.material_type') }}">
  <a href="{{ $chipUrl(null) }}" @if ($cur === '') aria-current="true" @endif><svg class="ic"><use href="#i-grid"/></svg>{{ __('site.mt_all') }}</a>
  @foreach ($families as $f)
    <a href="{{ $chipUrl($f['code']) }}" @if ($cur === $f['code'] || str_starts_with($cur, $f['code'].'.')) aria-current="true" @endif><svg class="ic"><use href="#i-hardware"/></svg>{{ $f['title'] }}</a>
  @endforeach
</nav>

<div class="mt-layout">
  <aside class="mt-side">
    <details class="mt-filters" open>
      <summary>{{ __('site.mt_filters') }}</summary>
      <form method="get" action="{{ route('site.materials.index') }}" class="mt-fform">
        @if (($filters['q'] ?? '') !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
        <label for="category">{{ __('site.material_type') }}</label>
        <select id="category" name="category">
          <option value="">{{ __('site.any') }}</option>
          @foreach ($families as $f)
            <optgroup label="{{ $f['title'] }}">
              <option value="{{ $f['code'] }}" @selected($cur === $f['code'])>{{ __('site.mt_all_in', ['name' => $f['title']]) }}</option>
              @foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected($cur === $c['code'])>{{ $c['title'] }}</option>@endforeach
            </optgroup>
          @endforeach
        </select>
        <label for="district">{{ __('site.district') }}</label>
        <select id="district" name="district">
          <option value="">{{ __('site.any') }}</option>
          @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(($filters['district'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
        </select>
        <label class="tgl mt-tgl"><input type="checkbox" name="in_stock" value="1" @checked($filters['in_stock'] ?? false)><span><strong>{{ __('site.in_stock_only') }}</strong></span></label>
        <button class="btn" type="submit">{{ __('site.mt_apply') }}</button>
        @if (array_filter($filters) !== [])<a class="mt-clear" href="{{ route('site.materials.index') }}">{{ __('site.mt_clear') }}</a>@endif
      </form>
    </details>
    @if ($siteUser)
      <div class="mt-rfq"><strong>{{ __('site.rfq_new') }}</strong><p>{{ __('site.rfq_cta') }}</p><a class="btn light" href="{{ route('site.rfqs.create') }}">{{ __('site.rfq_new') }} →</a></div>
    @endif
  </aside>

  <div class="mt-main">
    @error('compare')<p class="error" role="alert">{{ $message }}</p>@enderror
    @if ($items === [])
      <div class="card empty-cta"><p>{{ __('site.no_materials') }}</p>
        @if (array_filter($filters) !== [])<a class="btn light" href="{{ route('site.materials.index') }}">{{ __('site.mt_clear') }}</a>@endif</div>
    @else
      <form method="get" action="{{ route('site.materials.compare') }}" id="compare" data-compare>
        <div class="mt-bar"><strong>{{ __('site.mt_count', ['n' => $total]) }}</strong><span class="muted">{{ __('site.mc_help') }}</span></div>
        @include('site.partials.ad-slot', ['slotPhoto' => 'steel'])
        <div class="mt-grid">
        @foreach ($items as $p)
          @php
            $href = route('site.materials.show', $p['id']);
            $out = $p['stock_status'] === 'out_of_stock';
          @endphp
          <article class="pc">
            <a class="pc-pic" href="{{ $href }}" tabindex="-1" aria-hidden="true">
              <img src="/img/site/photos/{{ \App\Support\SiteIcons::sample('material', $loop->index, $p['category']['code'] ?? null) }}.jpg" alt="" loading="lazy" width="640" height="480">
              <span class="pc-tag">{{ $p['category']['title'] }}</span><span class="sample">{{ __('site.sample_pic') }}</span>
            </a>
            <label class="pc-cmp" title="{{ __('site.mc_this') }}"><input type="checkbox" name="ids[]" value="{{ $p['id'] }}"><span>{{ __('site.mc_this') }}</span></label>
            <div class="pc-body">
              <h2><a href="{{ $href }}">{{ $p['name'] }}</a></h2>
              <p class="pc-sup"><svg class="ic"><use href="#i-store"/></svg><span>{{ $p['supplier']['name'] }}</span>@if ($p['supplier']['verification'])<span class="vchip">✓ {{ __('site.checked_by_team') }}</span>@endif</p>
              <p class="pc-loc"><svg class="ic"><use href="#i-pin"/></svg>{{ $p['district']['name'] }}</p>
              <div class="pc-foot">
                <p class="pc-price">@if ($p['pricing'] === 'fixed')<strong>LKR {{ \App\Support\Money::format($p['price']) }}</strong><small>/ {{ __('site.unit_'.$p['unit']) }}</small>@else<strong class="ask">{{ __('site.ask_for_price') }}</strong>@endif</p>
                <span class="pc-stock {{ $out ? 'out' : 'in' }}">{{ __('site.stock_'.$p['stock_status']) }}</span>
              </div>
            </div>
          </article>
        @endforeach
        </div>
        <div class="mt-cmpbar" data-compare-bar><span data-compare-count>0</span> <span>{{ __('site.mt_selected') }}</span>
          <button class="btn accent" type="submit">{{ __('site.mc_compare') }}</button></div>
      </form>
      @include('site.partials.pager', ['page' => $page, 'preview' => $preview ?? null])
    @endif
  </div>
</div>
@endsection
