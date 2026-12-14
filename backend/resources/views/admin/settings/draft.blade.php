@extends('layouts.admin')
@section('title', __('admin.config.draft_title'))
@section('main_class', 'wide')
@section('content')
<div class="card">
  <h1>{{ __('admin.config.draft_title') }}</h1>
  <p>{{ __('admin.state.'.$draft->state) }} · {{ $draft->author?->name }}@if ($draft->based_on_version) · {{ __('admin.config.based_on', ['version' => $draft->based_on_version]) }}@endif @if ($draft->note) · {{ $draft->note }}@endif</p>
  <p>{{ __('admin.config.changed_count', ['count' => count($changed)]) }}</p>
</div>

@if ($editable)
<form method="post" action="{{ route('admin.settings.draft.update', $draft->id) }}">
  @csrf
@endif
<table>
  <thead><tr><th>{{ __('admin.config.setting') }}</th><th>{{ __('admin.config.live_value') }}</th><th>{{ __('admin.config.draft_value') }}</th></tr></thead>
  <tbody>
  @foreach ($definitions as $key => $def)
    @php($field = str_replace('.', '__', $key))
    @php($value = old($field) !== null && ! in_array($def->type, ['localized', 'module', 'theme', 'home', 'districts', 'kinds'], true) ? old($field) : ($draft->values[$key] ?? $def->default))
    <tr>
      <td>@if (in_array($key, $changed, true))<span class="pill">{{ __('admin.config.changed') }}</span> @endif{{ __('admin.config.keys.'.str_replace('.', '_', $key)) }}<br><code class="muted">{{ $key }}</code></td>
      <td>@include('admin.settings._value', ['def' => $def, 'value' => $live[$key]])</td>
      <td>
        @if (! $editable)
          @include('admin.settings._value', ['def' => $def, 'value' => $draft->values[$key] ?? $def->default])
        @elseif ($def->type === 'bool')
          <select name="{{ $field }}" aria-label="{{ $key }}"><option value="1" @selected($value === true || $value === '1')>{{ __('admin.config.yes') }}</option><option value="0" @selected($value === false || $value === '0')>{{ __('admin.config.no') }}</option></select>
        @elseif ($def->type === 'districts')
          {{-- Hidden marker so "none selected" is still posted. --}}
          <input type="hidden" name="{{ $field }}[]" value="">
          @foreach (\App\Domain\Geo\Support\SriLankaGeo::PROVINCES as $pCode => $p)
            <fieldset><legend>{{ $p[app()->getLocale()] ?? $p['en'] }}</legend>
            @foreach (\App\Domain\Geo\Support\SriLankaGeo::DISTRICTS as $dCode => $d)
              @if ($d['province'] === $pCode)
                <label class="inline-check"><input type="checkbox" name="{{ $field }}[]" value="{{ $dCode }}" @checked(in_array($dCode, $value, true))> {{ $d[app()->getLocale()] ?? $d['en'] }}</label>
              @endif
            @endforeach
            </fieldset>
          @endforeach
        @elseif ($def->type === 'kinds')
          <input type="hidden" name="{{ $field }}[]" value="">
          @foreach (\App\Domain\Notifications\Support\NotificationKinds::ALL as $k)
            <label class="inline-check"><input type="checkbox" name="{{ $field }}[]" value="{{ $k }}" @checked(in_array($k, $value, true))> {{ __('admin.notify.kinds.'.$k) }}</label>
          @endforeach
        @elseif ($def->type === 'theme')
          @include('admin.settings._theme_editor', ['field' => $field, 'value' => $value])
        @elseif ($def->type === 'home')
          @include('admin.settings._home_editor', ['field' => $field, 'key' => $key, 'value' => $value])
        @elseif ($def->type === 'module')
          @foreach (['customer', 'provider'] as $aud)
            <label for="{{ $field }}-{{ $aud }}">{{ __('admin.config.audience_'.$aud) }}</label>
            <select id="{{ $field }}-{{ $aud }}" name="{{ $field }}[{{ $aud }}]"><option value="1" @selected($value[$aud] ?? false)>{{ __('admin.config.yes') }}</option><option value="0" @selected(! ($value[$aud] ?? false))>{{ __('admin.config.no') }}</option></select>
          @endforeach
          <label for="{{ $field }}-min">{{ __('admin.config.min_app_version') }}</label>
          <input id="{{ $field }}-min" name="{{ $field }}[min_app_version]" maxlength="12" value="{{ $value['min_app_version'] ?? '0.0.0' }}">
        @elseif ($def->type === 'localized')
          @foreach (['en', 'si', 'ta'] as $loc)
            <label for="{{ $field }}-{{ $loc }}">{{ $loc }}</label>
            <input id="{{ $field }}-{{ $loc }}" name="{{ $field }}[{{ $loc }}]" lang="{{ $loc }}" maxlength="{{ $def->bounds['max_length'] ?? 300 }}" value="{{ old($field.'.'.$loc, $value[$loc] ?? '') }}">
          @endforeach
        @elseif ($def->type === 'int')
          <input name="{{ $field }}" inputmode="numeric" aria-label="{{ $key }}" value="{{ $value }}">
        @else
          <input name="{{ $field }}" aria-label="{{ $key }}" maxlength="{{ $def->bounds['max_length'] ?? 300 }}" value="{{ $value }}">
        @endif
        @error($field)<p class="error">{{ $message }}</p>@enderror
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
@if ($editable)
  <button class="primary" type="submit">{{ __('admin.config.save_draft') }}</button>
</form>
@endif
@include('admin.settings._preview', ['values' => $draft->values])
@if ($editable)

<div class="card">
  <h2>{{ __('admin.send_for_approval') }}</h2>
  <p class="muted">{{ __('admin.two_person_rule') }}</p>
  <form method="post" action="{{ route('admin.settings.draft.submit', $draft->id) }}">
    @csrf
    <label for="reason">{{ __('admin.reason') }}</label>
    <textarea id="reason" name="reason" rows="2" minlength="10" maxlength="500" required>{{ old('reason') }}</textarea>
    @error('reason')<p class="error">{{ $message }}</p>@enderror
    <label for="effective_at">{{ __('admin.config.schedule') }}</label>
    <input id="effective_at" name="effective_at" type="datetime-local" value="{{ old('effective_at') }}">
    <button class="primary" type="submit">{{ __('admin.send_for_approval') }}</button>
  </form>
  <form method="post" action="{{ route('admin.settings.draft.discard', $draft->id) }}">@csrf <button class="link" type="submit">{{ __('admin.config.discard') }}</button></form>
</div>
@endif
@endsection
