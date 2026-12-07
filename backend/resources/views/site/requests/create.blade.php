@extends('site.layout')
@section('title', __('site.new_request'))
@section('noindex', '1')
@section('content')
<div class="narrow card">
  <h1>{{ __('site.new_request') }}</h1>
  <p class="muted">{{ __('site.privacy_note') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('site.requests.store') }}">@csrf
    <label for="category">{{ __('site.service') }}</label>
    <select id="category" name="category" required>
      <option value="">—</option>
      @foreach ($families as $f)
        <optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(old('category', $preset) === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>
      @endforeach
    </select>
    @error('category')<p class="error">{{ $message }}</p>@enderror
    <label for="title">{{ __('site.title_label') }}</label>
    <input id="title" name="title" maxlength="120" value="{{ old('title') }}" required>
    @error('title')<p class="error">{{ $message }}</p>@enderror
    <label for="description">{{ __('site.describe') }}</label>
    <textarea id="description" name="description" rows="6" maxlength="3000" required>{{ old('description') }}</textarea>
    @error('description')<p class="error">{{ $message }}</p>@enderror
    <label for="district">{{ __('site.district') }}</label>
    <select id="district" name="district" required>
      <option value="">—</option>
      @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach
    </select>
    <label for="area">{{ __('site.area_label') }}</label>
    <input id="area" name="area" maxlength="60" value="{{ old('area') }}">
    <label for="timing">{{ __('site.when') }}</label>
    <select id="timing" name="timing">
      @foreach (['urgent', 'this_week', 'this_month', 'flexible'] as $tm)<option value="{{ $tm }}" @selected(old('timing', 'flexible') === $tm)>{{ __('site.timing_'.$tm) }}</option>@endforeach
    </select>
    <label for="budget_min">{{ __('site.budget_min') }}</label><input id="budget_min" name="budget_min" inputmode="decimal" value="{{ old('budget_min') }}">
    <label for="budget_max">{{ __('site.budget_max') }}</label><input id="budget_max" name="budget_max" inputmode="decimal" value="{{ old('budget_max') }}">
    @foreach (['budget_min', 'budget_max', 'district', 'area', 'timing'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
    <button class="btn" type="submit">{{ __('site.post_request') }}</button>
  </form>
</div>
@endsection
