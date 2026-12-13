@extends('site.layout')
@section('title', __('site.jb_nav'))
@section('content')
<h1>{{ __('site.jb_nav') }}</h1>
<p class="muted">{{ __('site.jb_intro') }}</p>
<p class="card" id="nofee"><strong>{{ __('site.jb_no_fee') }}</strong></p>
<form method="get" action="{{ route('site.jobs.index') }}" class="card">
  <label for="skill">{{ __('site.jb_skill') }}</label>
  <select id="skill" name="skill">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($skills as $s)<option value="{{ $s['code'] }}" @selected(($filters['skill'] ?? '') === $s['code'])>{{ $s['title'] }}</option>@endforeach
  </select>
  <label for="district">{{ __('site.district') }}</label>
  <select id="district" name="district">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(($filters['district'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
  </select>
  <label for="employment_type">{{ __('site.jb_type') }}</label>
  <select id="employment_type" name="employment_type">
    <option value="">{{ __('site.any') }}</option>
    @foreach ($types as $ty)<option value="{{ $ty }}" @selected(($filters['employment_type'] ?? '') === $ty)>{{ __('site.jb_t_'.$ty) }}</option>@endforeach
  </select>
  <label for="q">{{ __('site.search_words') }}</label><input id="q" name="q" maxlength="80" value="{{ $filters['q'] ?? '' }}">
  <button class="btn" type="submit">{{ __('site.search') }}</button>
</form>
@if ($items === [])
  <p class="card">{{ __('site.jb_none') }}</p>
@else
  <div class="grid">
  @foreach ($items as $v)
    <article class="card">
      <h2><a href="{{ route('site.jobs.show', $v['id']) }}">{{ $v['title'] }}</a></h2>
      <p class="muted">{{ $v['employer']['name'] }}@if ($v['employer']['verification']) · <span class="sponsored">✓ {{ __('site.jb_verified') }}</span>@endif</p>
      <p>{{ $v['town'] }}, {{ $v['district']['name'] }} · {{ __('site.jb_t_'.$v['employment_type']) }}</p>
      <p><strong>@include('site.jobs._pay', ['v' => $v])</strong></p>
    </article>
  @endforeach
  </div>
  <p>
    @if ($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">← {{ __('site.previous') }}</a>@endif
    @if ($page->nextPageUrl()) <a href="{{ $page->nextPageUrl() }}">{{ __('site.next') }} →</a>@endif
  </p>
@endif
@endsection
