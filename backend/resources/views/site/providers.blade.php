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
  <p class="card">{{ __('site.no_providers') }}</p>
@else
  <div class="grid">
  @foreach ($items as $p)
    <article class="card">
      @include('site.partials.card-photo', ['href' => route('site.provider', $p['id']), 'photo' => \App\Support\SiteIcons::sample('provider', $loop->index, $p['services'][0]['category'] ?? null)])
      @php($words = preg_split('/\s+/u', trim($p['name'])) ?: [''])
      <div class="card-head"><span class="avatar a{{ crc32($p['name']) % 5 }}" aria-hidden="true">{{ mb_strtoupper(count($words) > 1 ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1) : mb_substr($words[0], 0, 2)) }}</span><h2><a href="{{ route('site.provider', $p['id']) }}">{{ $p['name'] }}</a></h2></div>
      @if ($p['verification'])<p><span class="verified">✓ {{ __('site.checked_by_team') }}</span></p>@endif
      @if ($p['rating']['count'] > 0)<p>★ {{ $p['rating']['average'] }} · {{ __('site.reviews_count', ['n' => $p['rating']['count']]) }}</p>@endif
      <p class="muted">{{ collect($p['districts'])->pluck('name')->take(4)->implode(', ') }}@if (count($p['districts']) > 4) …@endif</p>
      <ul>@foreach (array_slice($p['services'], 0, 3) as $s)<li>{{ $s['title'] }} — @include('site._price', ['s' => $s])</li>@endforeach</ul>
    </article>
  @endforeach
  </div>
  <p>
    @if ($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">← {{ __('site.previous') }}</a>@endif
    @if ($page->nextPageUrl()) <a href="{{ $page->nextPageUrl() }}">{{ __('site.next') }} →</a>@endif
  </p>
@endif
@endsection
