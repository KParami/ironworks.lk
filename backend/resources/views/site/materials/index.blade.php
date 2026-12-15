@extends('site.layout')
@section('title', __('site.materials'))
@section('content')
@include('site.partials.list-head', ['title' => __('site.materials'), 'intro' => __('site.materials_intro'), 'photo' => 'steel'])
@if ($siteUser)<p><a class="btn secondary" href="{{ route('site.rfqs.create') }}">{{ __('site.rfq_new') }}</a> <span class="muted">{{ __('site.rfq_cta') }}</span></p>@endif
<form method="get" action="{{ route('site.materials.index') }}" class="card filters">
  <div class="f">
  <label for="category">{{ __('site.material_type') }}</label>
  <select id="category" name="category">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($families as $f)
      <optgroup label="{{ $f['title'] }}">
        @foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(($filters['category'] ?? '') === $c['code'])>{{ $c['title'] }}</option>@endforeach
      </optgroup>
    @endforeach
  </select>
  </div>
  <div class="f">
  <label for="district">{{ __('site.district') }}</label>
  <select id="district" name="district">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(($filters['district'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
  </select>
  </div>
  <div class="f">
  <label for="q">{{ __('site.search_words') }}</label><input id="q" name="q" maxlength="60" value="{{ $filters['q'] ?? '' }}">
  </div>
  <div class="f f-check"><label><input type="checkbox" name="in_stock" value="1" @checked($filters['in_stock'] ?? false)> {{ __('site.in_stock_only') }}</label></div>
  <div class="f f-btn"><button class="btn" type="submit">{{ __('site.search') }}</button></div>
</form>
@error('compare')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($items === [])
  <p class="card">{{ __('site.no_materials') }}</p>
@else
  <form method="get" action="{{ route('site.materials.compare') }}" id="compare">
  <p class="muted">{{ __('site.mc_help') }} <button class="btn secondary" type="submit">{{ __('site.mc_compare') }}</button></p>
  <div class="grid">
  @foreach ($items as $p)
    @php
      $href = route('site.materials.show', $p['id']);
    @endphp
    <article class="card lcard">
      @include('site.partials.card-photo', ['href' => $href, 'tag' => $p['category']['title'], 'photo' => \App\Support\SiteIcons::sample('material', $loop->index, $p['category']['code'] ?? null)])
      <div class="lc-body">
        <h2><a href="{{ $href }}">{{ $p['name'] }}</a></h2>
        <p class="lc-meta"><svg class="ic"><use href="#i-store"/></svg><span>{{ $p['supplier']['name'] }}@if ($p['supplier']['verification']) <span class="vchip">✓ {{ __('site.checked_by_team') }}</span>@endif</span></p>
        <p class="lc-meta"><svg class="ic"><use href="#i-pin"/></svg><span>{{ $p['district']['name'] }}</span></p>
        <div class="lc-foot"><strong>@if ($p['pricing'] === 'fixed')LKR {{ \App\Support\Money::format($p['price']) }} <small>/ {{ __('site.unit_'.$p['unit']) }}</small>@else{{ __('site.ask_for_price') }}@endif</strong>
          <span class="chip {{ $p['stock_status'] === 'out_of_stock' ? 'wait' : 'ok' }}">{{ __('site.stock_'.$p['stock_status']) }}</span></div>
        <label class="lc-cmp"><input type="checkbox" name="ids[]" value="{{ $p['id'] }}"> {{ __('site.mc_this') }}</label>
      </div>
    </article>
  @endforeach
  </div>
  </form>
  <p>
    @if ($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">← {{ __('site.previous') }}</a>@endif
    @if ($page->nextPageUrl()) <a href="{{ $page->nextPageUrl() }}">{{ __('site.next') }} →</a>@endif
  </p>
@endif
@endsection
