@extends('site.layout')
@section('title', __('site.rfq_new'))
@section('noindex', '1')
@section('content')
<p><a href="{{ route('site.rfqs.index') }}">← {{ __('site.rfq_mine') }}</a></p>
<h1>{{ __('site.rfq_new') }}</h1>
<p class="muted">{{ __('site.rfq_intro') }}</p>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($errors->any() && ! $errors->has('form'))<p class="error" role="alert">{{ __('site.rfq_check_form') }}</p>@endif
<form method="post" action="{{ route('site.rfqs.store') }}" class="card">@csrf
  <label for="title">{{ __('site.rfq_title') }}</label><input id="title" name="title" minlength="5" maxlength="120" required value="{{ old('title') }}">
  <fieldset><legend>{{ __('site.rfq_lines') }}</legend>
    <p class="muted">{{ __('site.rfq_lines_help') }}</p>
    @for ($i = 0; $i < $lines; $i++)
      <div class="row">
        <label for="c{{ $i }}">{{ __('site.rfq_type') }} {{ $i + 1 }}</label>
        <select id="c{{ $i }}" name="items[{{ $i }}][category]">
          @foreach ($cats as $c)<option value="{{ $c['code'] }}" @selected(old("items.$i.category") === $c['code'])>{{ $c['title'] }}</option>@endforeach
        </select>
        <label for="d{{ $i }}">{{ __('site.rfq_spec') }}</label><input id="d{{ $i }}" name="items[{{ $i }}][description]" maxlength="300" value="{{ old("items.$i.description") }}">
        <label for="q{{ $i }}">{{ __('site.rfq_qty') }}</label><input id="q{{ $i }}" name="items[{{ $i }}][quantity]" inputmode="decimal" value="{{ old("items.$i.quantity") }}">
        <label for="u{{ $i }}">{{ __('site.rfq_unit') }}</label>
        <select id="u{{ $i }}" name="items[{{ $i }}][unit]">@foreach ($units as $u)<option value="{{ $u }}" @selected(old("items.$i.unit") === $u)>{{ __('site.unit_'.$u) }}</option>@endforeach</select>
      </div>
    @endfor
  </fieldset>
  <label for="district">{{ __('site.district') }}</label>
  <select id="district" name="district" required>@foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select>
  <label for="town">{{ __('site.rfq_town') }}</label><input id="town" name="town" maxlength="60" required value="{{ old('town') }}">
  <label for="required_by">{{ __('site.rfq_required_by') }}</label><input id="required_by" name="required_by" type="date" required value="{{ old('required_by') }}">
  <label for="fulfilment">{{ __('site.rfq_fulfilment') }}</label>
  <select id="fulfilment" name="fulfilment">@foreach (['delivery', 'collection', 'either'] as $f)<option value="{{ $f }}" @selected(old('fulfilment') === $f)>{{ __('site.rfq_ful_'.$f) }}</option>@endforeach</select>
  <label for="closes_in_days">{{ __('site.rfq_closes_in') }}</label>
  <select id="closes_in_days" name="closes_in_days">@foreach ([3, 7, 14] as $n)<option value="{{ $n }}" @selected((int) old('closes_in_days', 7) === $n)>{{ __('site.rfq_days', ['n' => $n]) }}</option>@endforeach</select>
  <label><input type="checkbox" name="alternatives_allowed" value="1" @checked(old('alternatives_allowed'))> {{ __('site.rfq_alternatives') }}</label>
  <label for="site_access">{{ __('site.rfq_site') }}</label><textarea id="site_access" name="site_access" rows="2" maxlength="1000">{{ old('site_access') }}</textarea>
  <p class="muted">{{ __('site.rfq_site_help') }}</p>
  <label for="notes">{{ __('site.rfq_notes') }}</label><textarea id="notes" name="notes" rows="3" maxlength="2000">{{ old('notes') }}</textarea>
  <button class="btn" type="submit">{{ __('site.rfq_send') }}</button>
</form>
@endsection
