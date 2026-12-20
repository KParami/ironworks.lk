@extends('site.layout')
@section('title', __('site.lab_new'))
@section('noindex', '1')
@section('content')
{{-- Request workers, step by step (IW-135, owner 2026-12-20). One form, four steps; without JavaScript all steps show
     one under the other and the form still works. Same fields and rules as before (SiteLabourController::store). --}}
@php
  $steps = [1 => __('site.wz_lab_1'), 2 => __('site.wz_lab_2'), 3 => __('site.wz_lab_3'), 4 => __('site.wz_lab_4')];
  $rows = max(1, collect(old('skill', []))->filter()->count());
@endphp
<p><a href="{{ route('site.labour.mine') }}">← {{ __('site.lab_my') }}</a></p>
<div class="wz" data-wizard>
  <header class="wz-head">
    <span class="wz-ic"><svg class="ic"><use href="#i-labour"/></svg></span>
    <div><h1>{{ __('site.lab_new') }}</h1><p>{{ __('site.lab_intro') }}</p></div>
  </header>
  <ol class="wz-steps" aria-hidden="true">
    @foreach ($steps as $n => $label)<li data-goto="{{ $n }}"><b>{{ $n }}</b><span>{{ $label }}</span></li>@endforeach
  </ol>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if ($errors->any() && ! $errors->has('form'))<p class="error" role="alert">{{ __('site.check_form') }}</p>@endif

  <form method="post" action="{{ route('site.labour.store') }}" class="wz-form" novalidate>@csrf
    <section class="wz-step" data-step="1" aria-labelledby="wz-t1">
      <h2 id="wz-t1"><small>{{ __('site.wz_step', ['n' => 1, 'all' => 4]) }}</small>{{ $steps[1] }}</h2>
      <label for="title">{{ __('site.lab_title') }}</label>
      <input id="title" name="title" minlength="5" maxlength="120" required value="{{ old('title') }}" placeholder="{{ __('site.wz_lab_title_ph') }}">
      <label for="description">{{ __('site.lab_description') }}</label>
      <textarea id="description" name="description" rows="5" minlength="10" maxlength="3000" required placeholder="{{ __('site.wz_lab_desc_ph') }}">{{ old('description') }}</textarea>
      <div class="wz-toggles">
        <label class="tgl"><input type="checkbox" name="urgent" value="1" @checked(old('urgent'))><span><strong>{{ __('site.lab_urgent') }}</strong><small>{{ __('site.lab_urgent_help') }}</small></span></label>
        <label class="tgl"><input type="checkbox" name="long_term" value="1" @checked(old('long_term'))><span><strong>{{ __('site.lab_long_term') }}</strong><small>{{ __('site.wz_lab_long_help') }}</small></span></label>
      </div>
    </section>

    <section class="wz-step" data-step="2" aria-labelledby="wz-t2">
      <h2 id="wz-t2"><small>{{ __('site.wz_step', ['n' => 2, 'all' => 4]) }}</small>{{ $steps[2] }}</h2>
      <div class="wz-rows" data-rows>
        @for ($i = 0; $i < 5; $i++)
          <div class="wz-row" data-row @if ($i >= $rows) data-spare @endif>
            <div class="f"><label for="skill-{{ $i }}">{{ __('site.lab_skill') }} {{ $i + 1 }}</label>
              <select id="skill-{{ $i }}" name="skill[{{ $i }}]" @if ($i === 0) required @endif>
                <option value="">{{ __('site.wz_pick_skill') }}</option>
                @foreach ($families as $f)
                  <optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(old('skill.'.$i) === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>
                @endforeach
              </select></div>
            <div class="f qty"><label for="qty-{{ $i }}">{{ __('site.lab_how_many') }}</label>
              <div class="stepper"><button type="button" data-step-by="-1" aria-label="−">−</button><input id="qty-{{ $i }}" name="quantity[{{ $i }}]" type="number" min="1" max="50" value="{{ old('quantity.'.$i, 1) }}"><button type="button" data-step-by="1" aria-label="+">+</button></div></div>
          </div>
        @endfor
        <button type="button" class="btn light wz-add" data-add-row><svg class="ic"><use href="#i-plus"/></svg>{{ __('site.wz_add_skill') }}</button>
      </div>
      <label for="qualifications">{{ __('site.lab_qualifications') }}</label>
      <input id="qualifications" name="qualifications" maxlength="500" value="{{ old('qualifications') }}">
      <p class="wz-label">{{ __('site.lab_provides') }}</p>
      <div class="chips">
        @foreach (\App\Domain\Labour\Services\LabourService::PROVIDES as $p)
          <label class="chip-c"><input type="checkbox" name="provides[]" value="{{ $p }}" @checked(in_array($p, (array) old('provides', []), true))><span>{{ __('site.lab_prov_'.$p) }}</span></label>
        @endforeach
      </div>
    </section>

    <section class="wz-step" data-step="3" aria-labelledby="wz-t3">
      <h2 id="wz-t3"><small>{{ __('site.wz_step', ['n' => 3, 'all' => 4]) }}</small>{{ $steps[3] }}</h2>
      <div class="grid2">
        <div class="f"><label for="district">{{ __('site.district') }}</label>
          <select id="district" name="district" required><option value="">—</option>
            @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
          </select></div>
        <div class="f"><label for="area">{{ __('site.area') }}</label><input id="area" name="area" maxlength="60" value="{{ old('area') }}"></div>
        <div class="f"><label for="start_date">{{ __('site.lab_start') }}</label><input id="start_date" name="start_date" type="date" min="{{ $today }}" required value="{{ old('start_date') }}"></div>
        <div class="f"><label for="end_date">{{ __('site.lab_end') }}</label><input id="end_date" name="end_date" type="date" min="{{ $today }}" required value="{{ old('end_date') }}"></div>
        <div class="f"><label for="hours">{{ __('site.lab_hours') }}</label><input id="hours" name="hours" maxlength="40" required value="{{ old('hours', '8.00–17.00') }}"></div>
        <div class="f"><label for="budget">{{ __('site.lab_budget') }}</label><input id="budget" name="budget_day_rate" inputmode="decimal" pattern="\d{1,9}(\.\d{1,2})?" value="{{ old('budget_day_rate') }}"></div>
      </div>
      <p class="wz-label">{{ __('site.lab_shift') }}</p>
      <div class="seg">
        @foreach (['day', 'night'] as $sh)<label><input type="radio" name="shift" value="{{ $sh }}" @checked(old('shift', 'day') === $sh)><span>{{ __('site.lab_shift_'.$sh) }}</span></label>@endforeach
      </div>
      <label for="facilities">{{ __('site.lab_facilities') }}</label><input id="facilities" name="facilities" maxlength="500" value="{{ old('facilities') }}">
      <label for="safety">{{ __('site.lab_safety') }}</label><input id="safety" name="safety" maxlength="500" value="{{ old('safety') }}">
    </section>

    <section class="wz-step" data-step="4" aria-labelledby="wz-t4">
      <h2 id="wz-t4"><small>{{ __('site.wz_step', ['n' => 4, 'all' => 4]) }}</small>{{ $steps[4] }}</h2>
      <p>{{ __('site.wz_review_intro') }}</p>
      <dl class="wz-summary" data-summary></dl>
      <p class="note">{{ __('site.request_privacy') }}</p>
      <p class="note">{{ __('site.lab_pay_note') }}</p>
    </section>

    <div class="wz-nav">
      <button type="button" class="btn light" data-prev>← {{ __('site.previous') }}</button>
      <button type="button" class="btn" data-next>{{ __('site.next') }} →</button>
      <button class="btn accent" type="submit" data-submit>{{ __('site.lab_post') }}</button>
    </div>
  </form>
</div>
@endsection
