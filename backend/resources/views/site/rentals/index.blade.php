@extends('site.layout')
@section('title', __('site.rentals'))
@section('content')
@include('site.partials.list-head', ['title' => __('site.rentals'), 'intro' => __('site.rentals_intro'), 'photo' => 'welding-machine'])
<form method="get" action="{{ route('site.rentals.index') }}" class="card filters">
  <div class="f">
  <label for="category">{{ __('site.equipment_type') }}</label>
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
  <input id="q" name="q" maxlength="60" value="{{ $filters['q'] ?? '' }}">
  </div>
  <div class="f">
  <label for="start">{{ __('site.from_date') }}</label><input id="start" name="start" type="date" value="{{ $filters['start'] ?? '' }}">
  </div>
  <div class="f">
  <label for="end">{{ __('site.to_date') }}</label><input id="end" name="end" type="date" value="{{ $filters['end'] ?? '' }}">
  </div>
  <div class="f f-btn"><button class="btn" type="submit">{{ __('site.search') }}</button></div>
</form>
@if ($items === [])
  <p class="card">{{ __('site.no_rentals') }}</p>
@else
  <div class="grid">
  @foreach ($items as $i)
    <article class="card">
      @include('site.partials.card-photo', ['href' => route('site.rentals.show', array_filter(['itemId' => $i['id'], 'start' => $filters['start'] ?? null, 'end' => $filters['end'] ?? null])), 'photo' => \App\Support\SiteIcons::sample('rental', $loop->index, $i['category']['code'] ?? null)])
      <div class="card-head"><h2><a href="{{ route('site.rentals.show', array_filter(['itemId' => $i['id'], 'start' => $filters['start'] ?? null, 'end' => $filters['end'] ?? null])) }}">{{ $i['title'] }}</a></h2></div>
      <p>{{ $i['provider']['name'] }}@if ($i['provider']['verification']) · <span class="sponsored">✓ {{ __('site.checked_by_team') }}</span>@endif</p>
      <p><strong>LKR {{ \App\Support\Money::format($i['rates']['day']) }}</strong> {{ __('site.per_day') }}</p>
      <p class="muted">{{ $i['category']['title'] }} · {{ $i['district']['name'] }}@if ($i['area']) · {{ $i['area'] }}@endif</p>
      @isset($i['available_units'])<p>{{ trans_choice('site.units_free', $i['available_units'], ['n' => $i['available_units']]) }}</p>@endisset
    </article>
  @endforeach
  </div>
  <p>
    @if ($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">← {{ __('site.previous') }}</a>@endif
    @if ($page->nextPageUrl()) <a href="{{ $page->nextPageUrl() }}">{{ __('site.next') }} →</a>@endif
  </p>
@endif
@endsection
