@extends('site.layout')
@section('title', __('site.jb_profile'))
@section('noindex', '1')
@section('content')
@php($p = $profile ?? [])
@php($sel = fn (string $k) => old($k, $k === 'skills' ? collect($p['skills'] ?? [])->pluck('code')->all() : ($p[$k] ?? [])))
<h1>{{ __('site.jb_profile') }}</h1>
<p class="muted">{{ __('site.jb_profile_private') }}</p>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if (! $worker)
  <form method="post" action="{{ route('site.jobs.profile.save') }}" class="card">@csrf
    <p>{{ __('site.jb_become_worker_help') }}</p>
    <input type="hidden" name="become_worker" value="1">
    <button class="btn" type="submit">{{ __('site.jb_become_worker') }}</button>
  </form>
@else
  <form method="post" action="{{ route('site.jobs.profile.save') }}" class="card">@csrf
    <label for="headline">{{ __('site.jb_headline') }}</label><input id="headline" name="headline" minlength="3" maxlength="120" required value="{{ old('headline', $p['headline'] ?? '') }}">
    @error('headline')<p class="error">{{ $message }}</p>@enderror
    <fieldset><legend>{{ __('site.jb_f_skills') }}</legend>
      @foreach ($skills as $s)<label><input type="checkbox" name="skills[]" value="{{ $s['code'] }}" @checked(in_array($s['code'], $sel('skills'), true))> {{ $s['title'] }}</label>@endforeach
    </fieldset>
    <label for="experience_years">{{ __('site.jb_f_experience_years') }}</label><input id="experience_years" name="experience_years" type="number" min="0" max="60" value="{{ old('experience_years', $p['experience_years'] ?? '') }}">
    <label for="qualifications">{{ __('site.jb_f_qualifications') }}</label><textarea id="qualifications" name="qualifications" rows="3" maxlength="1000">{{ old('qualifications', $p['qualifications'] ?? '') }}</textarea>
    <fieldset><legend>{{ __('site.jb_f_languages') }}</legend>
      @foreach (['si' => 'සිංහල', 'ta' => 'தமிழ்', 'en' => 'English'] as $code => $name)<label><input type="checkbox" name="languages[]" value="{{ $code }}" @checked(in_array($code, $sel('languages'), true))> {{ $name }}</label>@endforeach
    </fieldset>
    <label for="available_from">{{ __('site.jb_f_available_from') }}</label><input id="available_from" name="available_from" type="date" value="{{ old('available_from', $p['available_from'] ?? '') }}">
    <fieldset><legend>{{ __('site.jb_districts') }}</legend>
      @foreach ($districts as $code => $d)<label><input type="checkbox" name="districts[]" value="{{ $code }}" @checked(in_array($code, $sel('districts'), true))> {{ $d[app()->getLocale()] ?? $d['en'] }}</label>@endforeach
    </fieldset>
    <fieldset><legend>{{ __('site.jb_job_types') }}</legend>
      @foreach ($types as $ty)<label><input type="checkbox" name="job_types[]" value="{{ $ty }}" @checked(in_array($ty, $sel('job_types'), true))> {{ __('site.jb_t_'.$ty) }}</label>@endforeach
    </fieldset>
    <label for="about">{{ __('site.jb_f_about') }}</label><textarea id="about" name="about" rows="4" maxlength="1000">{{ old('about', $p['about'] ?? '') }}</textarea>
    <label><input type="checkbox" name="alerts" value="1" @checked(old('alerts', $p['alerts'] ?? true))> {{ __('site.jb_alerts') }}</label>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
  <p><a href="{{ route('site.jobs.mine') }}">{{ __('site.jb_my') }}</a></p>
@endif
@endsection
