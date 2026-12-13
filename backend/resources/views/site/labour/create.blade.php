@extends('site.layout')
@section('title', __('site.lab_new'))
@section('noindex', '1')
@section('content')
<p><a href="{{ route('site.labour.mine') }}">← {{ __('site.lab_my') }}</a></p>
<div class="card">
  <h1>{{ __('site.lab_new') }}</h1>
  <p>{{ __('site.lab_intro') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if ($errors->any() && ! $errors->has('form'))<p class="error" role="alert">{{ __('site.check_form') }}</p>@endif
  <form method="post" action="{{ route('site.labour.store') }}">@csrf
    <label for="title">{{ __('site.lab_title') }}</label><input id="title" name="title" minlength="5" maxlength="120" required value="{{ old('title') }}">
    <label for="description">{{ __('site.lab_description') }}</label>
    <textarea id="description" name="description" rows="4" minlength="10" maxlength="3000" required>{{ old('description') }}</textarea>
    <fieldset>
      <legend>{{ __('site.lab_workers_needed') }}</legend>
      @for ($i = 0; $i < 5; $i++)
        <div class="row">
          <label for="skill-{{ $i }}">{{ __('site.lab_skill') }} {{ $i + 1 }}</label>
          <select id="skill-{{ $i }}" name="skill[{{ $i }}]" @if ($i === 0) required @endif>
            <option value="">—</option>
            @foreach ($families as $f)
              <optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(old('skill.'.$i) === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>
            @endforeach
          </select>
          <label for="qty-{{ $i }}">{{ __('site.lab_how_many') }}</label>
          <input id="qty-{{ $i }}" name="quantity[{{ $i }}]" type="number" min="1" max="50" value="{{ old('quantity.'.$i, 1) }}">
        </div>
      @endfor
    </fieldset>
    <label for="district">{{ __('site.district') }}</label>
    <select id="district" name="district" required>
      <option value="">—</option>
      @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
    </select>
    <label for="area">{{ __('site.area') }}</label><input id="area" name="area" maxlength="60" value="{{ old('area') }}">
    <label for="start_date">{{ __('site.lab_start') }}</label><input id="start_date" name="start_date" type="date" min="{{ $today }}" required value="{{ old('start_date') }}">
    <label for="end_date">{{ __('site.lab_end') }}</label><input id="end_date" name="end_date" type="date" min="{{ $today }}" required value="{{ old('end_date') }}">
    <label for="hours">{{ __('site.lab_hours') }}</label><input id="hours" name="hours" maxlength="40" required value="{{ old('hours') }}">
    <label for="facilities">{{ __('site.lab_facilities') }}</label><input id="facilities" name="facilities" maxlength="500" value="{{ old('facilities') }}">
    <label for="safety">{{ __('site.lab_safety') }}</label><input id="safety" name="safety" maxlength="500" value="{{ old('safety') }}">
    <label for="budget">{{ __('site.lab_budget') }}</label><input id="budget" name="budget_day_rate" inputmode="decimal" pattern="\d{1,9}(\.\d{1,2})?" value="{{ old('budget_day_rate') }}">
    <fieldset>
      <legend>{{ __('site.lab_shift') }}</legend>
      @foreach (['day', 'night'] as $sh)
        <label><input type="radio" name="shift" value="{{ $sh }}" @checked(old('shift', 'day') === $sh)> {{ __('site.lab_shift_'.$sh) }}</label>
      @endforeach
    </fieldset>
    <label for="qualifications">{{ __('site.lab_qualifications') }}</label><input id="qualifications" name="qualifications" maxlength="500" value="{{ old('qualifications') }}">
    <fieldset>
      <legend>{{ __('site.lab_provides') }}</legend>
      @foreach (\App\Domain\Labour\Services\LabourService::PROVIDES as $p)
        <label><input type="checkbox" name="provides[]" value="{{ $p }}" @checked(in_array($p, (array) old('provides', []), true))> {{ __('site.lab_prov_'.$p) }}</label>
      @endforeach
    </fieldset>
    <label><input type="checkbox" name="urgent" value="1" @checked(old('urgent'))> {{ __('site.lab_urgent') }} — <span class="muted">{{ __('site.lab_urgent_help') }}</span></label>
    <label><input type="checkbox" name="long_term" value="1" @checked(old('long_term'))> {{ __('site.lab_long_term') }}</label>
    <p class="muted">{{ __('site.request_privacy') }}</p>
    <p class="muted">{{ __('site.lab_pay_note') }}</p>
    <button class="btn" type="submit">{{ __('site.lab_post') }}</button>
  </form>
</div>
@endsection
