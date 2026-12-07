@extends('site.layout')
@section('title', __('site.providers'))
@section('content')
<h1>{{ __('site.providers') }}</h1>
<form method="get" action="{{ route('site.providers') }}" class="card">
  <label for="category">{{ __('site.service') }}</label>
  <select id="category" name="category">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($families as $f)
      <optgroup label="{{ $f['title'] }}">
        @foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(($filters['category'] ?? '') === $c['code'])>{{ $c['title'] }}</option>@endforeach
      </optgroup>
    @endforeach
  </select>
  <label for="district">{{ __('site.district') }}</label>
  <select id="district" name="district">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(($filters['district'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
  </select>
  <label for="q">{{ __('site.search_words') }}</label>
  <input id="q" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}">
  <button class="btn" type="submit">{{ __('site.search') }}</button>
</form>
@if ($items === [])
  <p class="card">{{ __('site.no_providers') }}</p>
@else
  <div class="grid">
  @foreach ($items as $p)
    <article class="card">
      <h2><a href="{{ route('site.provider', $p['id']) }}">{{ $p['name'] }}</a></h2>
      @if ($p['verification'])<p><span class="sponsored">✓ {{ __('site.checked_by_team') }}</span></p>@endif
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
