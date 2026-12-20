@extends('site.layout')
@section('title', __('site.providers'))
@section('content')
@include('site.partials.list-head', ['title' => __('site.providers'), 'intro' => __('site.lh_providers'), 'photo' => 'welding'])
<form method="get" action="{{ route('site.providers') }}" class="card filters">
  <div class="f">
  <label for="category">{{ __('site.service') }}</label>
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
  <label for="q">{{ __('site.search_words') }}</label>
  <input id="q" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}">
  </div>
  <div class="f f-btn"><button class="btn" type="submit">{{ __('site.search') }}</button></div>
</form>
@if ($items === [])
  {{-- IW-132: an empty search still gives a way forward — post the job and let providers come to you. --}}
  <div class="card empty-cta"><p>{{ __('site.no_providers') }}</p><p class="muted">{{ __('site.no_providers_next') }}</p>
    <a class="btn accent" href="{{ $siteUser ? route('site.requests.create') : route('site.sign-in') }}"><svg class="ic"><use href="#i-plus"/></svg>{{ __('site.mega_post') }}</a></div>
@else
  <div class="grid">
  @foreach ($items as $p)
    @php
      $href = route('site.provider', $p['id']);
    @endphp
    @php
      $words = preg_split('/\s+/u', trim($p['name'])) ?: [''];
    @endphp
    <article class="card lcard">
      @include('site.partials.card-photo', ['href' => $href, 'tag' => $p['services'][0]['category_title'] ?? null, 'photo' => \App\Support\SiteIcons::sample('provider', $loop->index, $p['services'][0]['category'] ?? null)])
      <div class="lc-body">
        <div class="lc-who"><span class="avatar a{{ crc32($p['name']) % 5 }}" aria-hidden="true">{{ mb_strtoupper(count($words) > 1 ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1) : mb_substr($words[0], 0, 2)) }}</span>
          <div><h2><a href="{{ $href }}">{{ $p['name'] }}</a></h2>@if ($p['verification'])<span class="verified">✓ {{ __('site.checked_by_team') }}</span>@endif</div></div>
        @if ($p['rating']['count'] > 0)<p class="lc-meta"><span class="star">★</span><span>{{ $p['rating']['average'] }} · {{ __('site.reviews_count', ['n' => $p['rating']['count']]) }}</span></p>@endif
        <p class="lc-meta"><svg class="ic"><use href="#i-pin"/></svg><span>{{ collect($p['districts'])->pluck('name')->take(4)->implode(', ') }}@if (count($p['districts']) > 4) …@endif</span></p>
        <ul class="lc-list">@foreach (array_slice($p['services'], 0, 3) as $s)<li><span>{{ $s['title'] }}</span><strong>@include('site._price', ['s' => $s])</strong></li>@endforeach</ul>
      </div>
    </article>
  @endforeach
  </div>
  @include('site.partials.pager', ['page' => $page, 'preview' => $preview ?? null])
@endif
@endsection
