@extends('site.layout')
@section('title', $v['title'] ?? __('site.emw_new'))
@section('noindex', '1')
@section('content')
@include('site.business.em._nav')
<h1>{{ $v['title'] ?? __('site.emw_new') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($v)
<div class="card" id="vacancy-status">
  <p>{{ $v['number'] }} · <span class="pill">{{ __('site.emw_st_'.$v['status']) }}</span>@if ($v['expires_at']) · {{ __('site.prw_expires', ['date' => \Illuminate\Support\Carbon::parse($v['expires_at'])->timezone('Asia/Colombo')->format('Y-m-d')]) }}@endif</p>
  @if ($v['staff_note'])<p class="notice">{{ __('site.prw_staff_note') }}: {{ $v['staff_note'] }}</p>@endif
  <div class="bz-actions">
    @if ($v['status'] === 'draft')
      <form method="post" action="{{ route('site.biz.em.vacancy.act', [$v['id'], 'publish']) }}" id="publish">@csrf
        <label><input type="checkbox" name="no_application_fee" value="1" required> {{ __('site.emw_no_fee_confirm') }}</label>
        <button class="btn" type="submit">{{ __('site.emw_publish') }}</button></form>
    @endif
    @if ($v['status'] === 'published')<form method="post" action="{{ route('site.biz.em.vacancy.act', [$v['id'], 'pause']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.emw_pause') }}</button></form>@endif
    @if ($v['status'] === 'paused')<form method="post" action="{{ route('site.biz.em.vacancy.act', [$v['id'], 'resume']) }}">@csrf <button class="btn" type="submit">{{ __('site.emw_resume') }}</button></form>@endif
    @if (in_array($v['status'], ['draft', 'published', 'paused'], true))<form method="post" action="{{ route('site.biz.em.vacancy.act', [$v['id'], 'close']) }}">@csrf <button class="link" type="submit">{{ __('site.emw_close') }}</button></form>@endif
  </div>
</div>

<div class="card" id="applications"><h2>{{ __('site.emw_applications') }}</h2>
  <p class="muted">{{ __('site.emw_shared_only') }}</p>
  @forelse ($applications as $a)
    <a class="bz-row bz-issue" href="{{ route('site.biz.em.application', $a['id']) }}" id="app-{{ $a['id'] }}">
      <span><strong>{{ $a['applicant'] }}</strong> · {{ $a['shared']['headline'] ?? '' }}<br><span class="muted">{{ $a['number'] }} · {{ \Illuminate\Support\Carbon::parse($a['created_at'])->timezone('Asia/Colombo')->format('Y-m-d') }}</span></span>
      <span class="pill">{{ __('site.jb_st_'.$a['status']) }}</span>
    </a>
  @empty
    <p>{{ __('site.emw_no_apps') }}</p>
  @endforelse
</div>
@endif

@if (! $v || ! in_array($v['status'], ['closed', 'expired'], true))
<div class="card">
  @php($val = fn (string $k, $d = null) => old($k, $v[$k] ?? $d))
  @php($skills = old('skills', collect($v['skills'] ?? [])->pluck('code')->all()))
  <form method="post" action="{{ $v ? route('site.biz.em.vacancy.update', $v['id']) : route('site.biz.em.vacancy.store') }}">@csrf
    <label for="title">{{ __('site.emw_title') }}</label><input id="title" name="title" required minlength="5" maxlength="120" value="{{ $val('title') }}">
    @error('title')<p class="error">{{ $message }}</p>@enderror
    <label for="duties">{{ __('site.jb_duties') }}</label><textarea id="duties" name="duties" rows="5" required minlength="20" maxlength="5000">{{ $val('duties') }}</textarea>
    @error('duties')<p class="error">{{ $message }}</p>@enderror
    <fieldset class="bz-checks"><legend>{{ __('site.lw_skills') }}</legend>
      @foreach ($families as $f)@foreach ($f['children'] as $c)<label><input type="checkbox" name="skills[]" value="{{ $c['code'] }}" @checked(in_array($c['code'], $skills, true))> {{ $c['title'] }}</label>@endforeach @endforeach
    </fieldset>
    <div class="bz-3">
      <div><label for="district">{{ __('site.district') }}</label><select id="district" name="district" required><option value="">—</option>
        @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district', $v['district']['code'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
      <div><label for="town">{{ __('site.prw_town') }}</label><input id="town" name="town" required minlength="2" maxlength="60" value="{{ $val('town') }}"></div>
      <div><label for="work_type">{{ __('site.jb_work') }}</label><select id="work_type" name="work_type">@foreach (['on_site', 'field', 'mixed'] as $x)<option value="{{ $x }}" @selected($val('work_type', 'on_site') === $x)>{{ __('site.jb_w_'.$x) }}</option>@endforeach</select></div>
      <div><label for="shift">{{ __('site.jb_shift') }}</label><select id="shift" name="shift">@foreach (['day', 'night', 'rotating', 'flexible'] as $x)<option value="{{ $x }}" @selected($val('shift', 'day') === $x)>{{ __('site.jb_s_'.$x) }}</option>@endforeach</select></div>
      <div><label for="employment_type">{{ __('site.jb_type') }}</label><select id="employment_type" name="employment_type">@foreach (['full_time', 'part_time', 'contract', 'temporary'] as $x)<option value="{{ $x }}" @selected($val('employment_type', 'full_time') === $x)>{{ __('site.jb_t_'.$x) }}</option>@endforeach</select></div>
      <div><label for="openings">{{ __('site.jb_openings') }}</label><input id="openings" name="openings" type="number" min="1" max="500" value="{{ $val('openings', 1) }}"></div>
      <div><label for="pay_basis">{{ __('site.jb_pay') }}</label><select id="pay_basis" name="pay_basis">@foreach (['month', 'day', 'hour', 'negotiable'] as $x)<option value="{{ $x }}" @selected(old('pay_basis', $v['pay']['basis'] ?? 'month') === $x)>{{ $x === 'negotiable' ? __('site.jb_negotiable') : __('site.jb_per_'.$x) }}</option>@endforeach</select></div>
      <div><label for="pay_min">{{ __('site.emw_pay_min') }}</label><input id="pay_min" name="pay_min" inputmode="decimal" value="{{ old('pay_min', $v['pay']['min'] ?? '') }}"></div>
      <div><label for="pay_max">{{ __('site.emw_pay_max') }}</label><input id="pay_max" name="pay_max" inputmode="decimal" value="{{ old('pay_max', $v['pay']['max'] ?? '') }}"></div>
    </div>
    <label for="requirements">{{ __('site.jb_requirements') }}</label><textarea id="requirements" name="requirements" rows="3" maxlength="2000">{{ $val('requirements') }}</textarea>
    <label for="safety">{{ __('site.jb_safety') }}</label><textarea id="safety" name="safety" rows="2" maxlength="1000">{{ $val('safety') }}</textarea>
    <label for="benefits">{{ __('site.jb_benefits') }}</label><textarea id="benefits" name="benefits" rows="2" maxlength="1000">{{ $val('benefits') }}</textarea>
    <input type="hidden" name="source_locale" value="{{ $v['source_locale'] ?? app()->getLocale() }}">
    <p class="muted">{{ __('site.bz_no_contact') }}</p>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>
@endif
@endsection
