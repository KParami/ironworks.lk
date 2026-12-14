@extends('site.layout')
@section('title', $i['title'] ?? __('site.rt_add_item'))
@section('noindex', '1')
@section('content')
@include('site.business.rt._nav')
<h1>{{ $i['title'] ?? __('site.rt_add_item') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($i && $i['hidden_reason'])<div class="notice">{{ __('site.hw_hidden') }}: {{ $i['hidden_reason'] }}</div>@endif
@if ($i)
<div class="card" id="publish-card">
  <p>{{ $i['published'] ? __('site.rt_is_published') : __('site.hw_is_draft') }}</p>
  @if (! $i['published'] && $i['units'] === [])<p class="muted">{{ __('site.rt_needs_unit') }}</p>@endif
  <form method="post" action="{{ route('site.biz.rt.item.publish', $i['id']) }}">@csrf
    <input type="hidden" name="published" value="{{ $i['published'] ? 0 : 1 }}">
    <button class="btn {{ $i['published'] ? 'secondary' : '' }}" type="submit">{{ $i['published'] ? __('site.hw_unpublish') : __('site.hw_publish') }}</button>
  </form>
</div>
@endif

<div class="card">
  @php($v = fn (string $k, $d = null) => old($k, $i[$k] ?? $d))
  <form method="post" action="{{ $i ? route('site.biz.rt.item.update', $i['id']) : route('site.biz.rt.item.store') }}">@csrf
    <label for="category">{{ __('site.rt_type') }}</label>
    <select id="category" name="category" required><option value="">—</option>
      @foreach ($families as $f)<optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(old('category', $i['category']['code'] ?? '') === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>@endforeach
    </select>
    @error('category')<p class="error">{{ $message }}</p>@enderror
    <label for="title">{{ __('site.rt_title') }}</label><input id="title" name="title" required minlength="3" maxlength="120" value="{{ $v('title') }}">
    @error('title')<p class="error">{{ $message }}</p>@enderror
    <label for="description">{{ __('site.hw_description') }}</label><textarea id="description" name="description" rows="4" required minlength="10" maxlength="3000">{{ $v('description') }}</textarea>
    @error('description')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-3">
      <div><label for="brand">{{ __('site.brand') }}</label><input id="brand" name="brand" maxlength="60" value="{{ $v('brand') }}"></div>
      <div><label for="model">{{ __('site.rt_model') }}</label><input id="model" name="model" maxlength="60" value="{{ $v('model') }}"></div>
      <div><label for="condition">{{ __('site.rt_condition') }}</label><select id="condition" name="condition"><option value="">—</option>
        @foreach (['new', 'good', 'fair'] as $c)<option value="{{ $c }}" @selected($v('condition') === $c)>{{ __('site.rt_cond_'.$c) }}</option>@endforeach</select></div>
    </div>
    <label for="specs">{{ __('site.rt_specs') }}</label><textarea id="specs" name="specs" rows="2" maxlength="1000">{{ $v('specs') }}</textarea>
    <div class="bz-3">
      <div><label for="rate_day">{{ __('site.rt_rate_day') }}</label><input id="rate_day" name="rate_day" inputmode="decimal" required value="{{ old('rate_day', $i['rates']['day'] ?? '') }}"></div>
      <div><label for="rate_week">{{ __('site.rt_rate_week') }}</label><input id="rate_week" name="rate_week" inputmode="decimal" value="{{ old('rate_week', $i['rates']['week'] ?? '') }}"></div>
      <div><label for="rate_month">{{ __('site.rt_rate_month') }}</label><input id="rate_month" name="rate_month" inputmode="decimal" value="{{ old('rate_month', $i['rates']['month'] ?? '') }}"></div>
      <div><label for="rate_hour">{{ __('site.rt_rate_hour') }}</label><input id="rate_hour" name="rate_hour" inputmode="decimal" value="{{ old('rate_hour', $i['rates']['hour'] ?? '') }}"></div>
      <div><label for="deposit">{{ __('site.deposit') }} (LKR)</label><input id="deposit" name="deposit" inputmode="decimal" value="{{ $v('deposit') }}"></div>
      <div><label for="min_days">{{ __('site.rt_min_days') }}</label><input id="min_days" name="min_days" type="number" min="1" max="90" value="{{ $v('min_days') }}"></div>
    </div>
    @error('rate_day')<p class="error">{{ $message }}</p>@enderror
    <label for="charges_note">{{ __('site.rt_charges_note') }}</label><textarea id="charges_note" name="charges_note" rows="2" maxlength="1000">{{ $v('charges_note') }}</textarea>
    <div class="bz-3">
      <div><label for="district">{{ __('site.district') }}</label><select id="district" name="district" required><option value="">—</option>
        @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district', $i['district']['code'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
      <div><label for="area">{{ __('site.area') }}</label><input id="area" name="area" maxlength="60" value="{{ $v('area') }}"></div>
      <div><label for="operator">{{ __('site.rt_operator') }}</label><select id="operator" name="operator">
        @foreach (['none', 'optional', 'required'] as $o)<option value="{{ $o }}" @selected($v('operator', 'none') === $o)>{{ __('site.rt_op_'.$o) }}</option>@endforeach</select></div>
    </div>
    <input type="hidden" name="delivery" value="0">
    <label><input type="checkbox" name="delivery" value="1" @checked(old('delivery', $i['delivery'] ?? false))> {{ __('site.rt_delivery') }}</label>
    <p class="muted">{{ __('site.bz_no_contact') }}</p>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>

@if ($i)
<div class="card" id="units-card">
  <h2>{{ __('site.rt_units') }}</h2>
  <p class="muted">{{ __('site.rt_units_help') }}</p>
  @foreach ($i['units'] as $u)
    <div class="bz-issue" id="unit-{{ $u['code'] }}">
      <p><strong>{{ $u['code'] }}</strong>@if ($u['serial']) · {{ $u['serial'] }}@endif · <span class="pill">{{ __('site.rt_ustatus_'.$u['status']) }}</span>
        · <a href="{{ route('site.biz.rt.unit', $u['id']) }}">{{ __('site.rt_unit_log') }}</a></p>
      @foreach ($u['blocks'] ?? [] as $bl)
        <p class="muted">{{ __('site.rt_block_'.$bl['kind']) }}: {{ $bl['start_date'] }} → {{ $bl['end_date'] }}@if ($bl['note']) · {{ $bl['note'] }}@endif
          @if (! $bl['booking_id'])<form method="post" action="{{ route('site.biz.rt.block.release', $bl['id']) }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.rt_release') }}</button></form>@endif</p>
      @endforeach
      <div class="bz-actions">
        @if (in_array($u['status'], ['needs_check', 'maintenance'], true))
          <form method="post" action="{{ route('site.biz.rt.unit.clear', $u['id']) }}">@csrf <input name="note" required minlength="3" maxlength="500" placeholder="{{ __('site.rt_checked_note') }}" aria-label="{{ __('site.rt_checked_note') }}"><button class="btn secondary" type="submit">{{ __('site.rt_mark_ready') }}</button></form>
        @endif
        @if ($u['status'] === 'available')
          <form method="post" action="{{ route('site.biz.rt.unit.status', $u['id']) }}">@csrf <input type="hidden" name="status" value="maintenance"><button class="link" type="submit">{{ __('site.rt_to_maintenance') }}</button></form>
        @endif
        @if ($u['status'] !== 'retired')
          <form method="post" action="{{ route('site.biz.rt.unit.status', $u['id']) }}">@csrf <input type="hidden" name="status" value="retired"><button class="link" type="submit">{{ __('site.rt_retire') }}</button></form>
        @endif
      </div>
      @if ($u['status'] !== 'retired')
      <form method="post" action="{{ route('site.biz.rt.unit.block', $u['id']) }}" class="bz-3">@csrf
        <div><label for="bs-{{ $u['id'] }}">{{ __('site.rt_block_from') }}</label><input id="bs-{{ $u['id'] }}" type="date" name="start_date" required></div>
        <div><label for="be-{{ $u['id'] }}">{{ __('site.rt_block_to') }}</label><input id="be-{{ $u['id'] }}" type="date" name="end_date" required></div>
        <div><label for="bk-{{ $u['id'] }}">{{ __('site.hw_reason') }}</label><select id="bk-{{ $u['id'] }}" name="kind"><option value="manual">{{ __('site.rt_block_manual') }}</option><option value="maintenance">{{ __('site.rt_block_maintenance') }}</option></select></div>
        <div><label for="bn-{{ $u['id'] }}">{{ __('site.bz_note') }}</label><input id="bn-{{ $u['id'] }}" name="note" maxlength="300"></div>
        <div><button class="btn secondary" type="submit">{{ __('site.rt_block') }}</button></div>
      </form>
      @endif
    </div>
  @endforeach
  <h2>{{ __('site.rt_add_unit') }}</h2>
  <form method="post" action="{{ route('site.biz.rt.unit.store', $i['id']) }}" class="bz-3">@csrf
    <div><label for="code">{{ __('site.rt_unit_code') }}</label><input id="code" name="code" required maxlength="30" placeholder="EX-01"></div>
    <div><label for="serial">{{ __('site.rt_serial') }}</label><input id="serial" name="serial" maxlength="60"></div>
    <div><label for="cnote">{{ __('site.rt_condition') }}</label><input id="cnote" name="condition_note" maxlength="500"></div>
    <div><button class="btn secondary" type="submit">{{ __('site.rt_add_unit') }}</button></div>
  </form>
  @error('code')<p class="error">{{ $message }}</p>@enderror
</div>
@endif
@endsection
