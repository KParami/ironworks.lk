@extends('site.layout')
@section('title', __('site.bz_profile'))
@section('noindex', '1')
@section('content')
@include('site.business._nav')
<h1>{{ __('site.bz_profile') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($missing === [])
  <p class="status" id="profile-listed">{{ __('site.bz_listed') }}</p>
@else
  <div class="notice" id="profile-missing">{{ __('site.bz_not_listed') }}<ul>@foreach ($missing as $m)<li>{{ __('site.bz_missing_'.$m) }}</li>@endforeach</ul></div>
@endif

<div class="card">
  <h2>{{ __('site.bz_about') }}</h2>
  <form method="post" action="{{ route('site.biz.profile.save') }}">@csrf
    <label for="public_name">{{ __('site.bz_public_name') }}</label>
    <input id="public_name" name="public_name" required minlength="2" maxlength="80" value="{{ old('public_name', $p?->public_name) }}">
    @error('public_name')<p class="error">{{ $message }}</p>@enderror
    <label for="bio">{{ __('site.bz_bio') }}</label>
    <textarea id="bio" name="bio" rows="4" maxlength="1000">{{ old('bio', $p?->bio) }}</textarea>
    @error('bio')<p class="error">{{ $message }}</p>@enderror
    <p class="muted">{{ __('site.bz_no_contact') }}</p>
    <div class="bz-3">
      <div><label for="years_experience">{{ __('site.bz_years') }}</label><input id="years_experience" name="years_experience" type="number" min="0" max="70" value="{{ old('years_experience', $p?->years_experience) }}"></div>
      <div><label for="team_size">{{ __('site.bz_team') }}</label><input id="team_size" name="team_size" type="number" min="1" max="10000" value="{{ old('team_size', $p?->team_size) }}"></div>
      <div><label for="base_district">{{ __('site.bz_base') }}</label><select id="base_district" name="base_district"><option value="">—</option>
        @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('base_district', $p?->base_district) === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
    </div>
    <input type="hidden" name="published" value="0">
    <label><input type="checkbox" name="published" value="1" @checked(old('published', $p?->published ?? false))> {{ __('site.bz_published') }}</label>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>

@if ($p)
<div class="card" id="services-card">
  <h2>{{ __('site.bz_services') }}</h2>
  <p class="muted">{{ __('site.bz_services_help', ['n' => $max]) }}</p>
  <form method="post" action="{{ route('site.biz.profile.services') }}">@csrf
    @php($rows = array_merge($services, array_fill(0, 3, ['category' => '', 'price_basis' => 'quote_only', 'price_amount' => null, 'unit' => null, 'note' => null])))
    @foreach (array_slice($rows, 0, $max) as $i => $s)
      <fieldset class="bz-svc">
        <legend>{{ __('site.bz_service_n', ['n' => $i + 1]) }}</legend>
        <select name="rows[{{ $i }}][category]" aria-label="{{ __('site.service') }}"><option value="">—</option>
          @foreach ($families as $f)<optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected($s['category'] === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>@endforeach
        </select>
        <select name="rows[{{ $i }}][price_basis]" aria-label="{{ __('site.bz_basis') }}">
          @foreach ($bases as $b)<option value="{{ $b }}" @selected($s['price_basis'] === $b)>{{ __('site.bz_sbasis_'.$b) }}</option>@endforeach
        </select>
        <input name="rows[{{ $i }}][price_amount]" inputmode="decimal" placeholder="LKR" aria-label="{{ __('site.bz_amount') }}" value="{{ $s['price_amount'] }}">
        <input name="rows[{{ $i }}][unit]" maxlength="30" placeholder="{{ __('site.bz_unit') }}" aria-label="{{ __('site.bz_unit') }}" value="{{ $s['unit'] }}">
        <input name="rows[{{ $i }}][note]" maxlength="200" placeholder="{{ __('site.bz_note') }}" aria-label="{{ __('site.bz_note') }}" value="{{ $s['note'] }}">
      </fieldset>
    @endforeach
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>

<div class="card" id="areas-card">
  <h2>{{ __('site.bz_areas') }}</h2>
  <p class="muted">{{ __('site.bz_areas_help') }}</p>
  <form method="post" action="{{ route('site.biz.profile.areas') }}">@csrf
    <div class="bz-checks">
      @foreach ($districts as $code => $d)
        <label><input type="checkbox" name="districts[]" value="{{ $code }}" @checked(in_array($code, $areas, true))> {{ $d[app()->getLocale()] ?? $d['en'] }}</label>
      @endforeach
    </div>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>
@endif
@endsection
