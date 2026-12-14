@extends('site.layout')
@section('title', $w['name'] ?? __('site.lw_add_worker'))
@section('noindex', '1')
@section('content')
@include('site.business.lb._nav')
<h1>{{ $w['name'] ?? __('site.lw_add_worker') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
<div class="card">
  @php($v = fn (string $k, $d = null) => old($k, $w[$k] ?? $d))
  @php($skills = old('skills', collect($w['skills'] ?? [])->pluck('code')->all()))
  <form method="post" action="{{ $w ? route('site.biz.lb.worker.update', $w['id']) : route('site.biz.lb.worker.store') }}">@csrf
    <label for="name">{{ __('site.lw_name') }}</label><input id="name" name="name" required minlength="2" maxlength="80" value="{{ $v('name') }}">
    @error('name')<p class="error">{{ $message }}</p>@enderror
    <p class="muted">{{ __('site.lw_no_ids') }}</p>
    <fieldset class="bz-checks"><legend>{{ __('site.lw_skills') }}</legend>
      @foreach ($families as $f)@foreach ($f['children'] as $c)
        <label><input type="checkbox" name="skills[]" value="{{ $c['code'] }}" @checked(in_array($c['code'], $skills, true))> {{ $c['title'] }}</label>
      @endforeach @endforeach
    </fieldset>
    @error('skills')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-3">
      <div><label for="experience_years">{{ __('site.lab_years') }}</label><input id="experience_years" name="experience_years" type="number" min="0" max="60" value="{{ $v('experience_years') }}"></div>
      <div><label for="district">{{ __('site.district') }}</label><select id="district" name="district" required><option value="">—</option>
        @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected($v('district') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
      <div><label for="work_radius_km">{{ __('site.lw_radius') }}</label><input id="work_radius_km" name="work_radius_km" type="number" min="1" max="300" value="{{ $v('work_radius_km') }}"></div>
      <div><label for="day_rate">{{ __('site.lw_day_rate') }}</label><input id="day_rate" name="day_rate" inputmode="decimal" value="{{ $v('day_rate') }}"></div>
      <div><label for="overtime_rate">{{ __('site.lw_ot_rate') }}</label><input id="overtime_rate" name="overtime_rate" inputmode="decimal" value="{{ $v('overtime_rate') }}"></div>
      <div><label for="shift">{{ __('site.lab_shift') }}</label><select id="shift" name="shift">
        @foreach (['any', 'day', 'night'] as $s)<option value="{{ $s }}" @selected($v('shift', 'any') === $s)>{{ __('site.lw_shift_'.$s) }}</option>@endforeach</select></div>
      <div><label for="available_from">{{ __('site.lw_available_from') }}</label><input id="available_from" name="available_from" type="date" value="{{ $v('available_from') }}"></div>
    </div>
    <label for="notes">{{ __('site.lw_notes') }}</label><textarea id="notes" name="notes" rows="2" maxlength="500">{{ $v('notes') }}</textarea>
    <h2>{{ __('site.lw_certs') }}</h2>
    <p class="muted">{{ __('site.lw_certs_help') }}</p>
    @php($certs = array_merge($w['certificates'] ?? [], array_fill(0, 2, [])))
    @foreach (array_slice($certs, 0, 10) as $i => $c)
      <div class="bz-3">
        <div><label for="cn-{{ $i }}">{{ __('site.lw_cert_name') }}</label><input id="cn-{{ $i }}" name="certificates[{{ $i }}][name]" maxlength="80" value="{{ old("certificates.$i.name", $c['name'] ?? '') }}"></div>
        <div><label for="ci-{{ $i }}">{{ __('site.lw_cert_issuer') }}</label><input id="ci-{{ $i }}" name="certificates[{{ $i }}][issuer]" maxlength="80" value="{{ old("certificates.$i.issuer", $c['issuer'] ?? '') }}"></div>
        <div><label for="ce-{{ $i }}">{{ __('site.lw_cert_expires') }}</label><input id="ce-{{ $i }}" type="date" name="certificates[{{ $i }}][expires_on]" value="{{ old("certificates.$i.expires_on", $c['expires_on'] ?? '') }}"></div>
      </div>
      @error("certificates.$i.name")<p class="error">{{ $message }}</p>@enderror
    @endforeach
    <input type="hidden" name="active" value="0">
    <label><input type="checkbox" name="active" value="1" @checked(old('active', $w['active'] ?? true))> {{ __('site.lw_active_help') }}</label>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>
@endsection
