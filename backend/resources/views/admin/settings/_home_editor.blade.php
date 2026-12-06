{{-- Home sections for one mode (CFG-04). Fixed section types and in-app actions only. --}}
@php($types = \App\Domain\Config\Support\HomeSections::TYPES)
@php($actions = \App\Domain\Config\Support\HomeSections::ACTIONS)
@php($tz = config('ironworks.display_timezone'))
@php($local = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone($tz)->format('Y-m-d\TH:i') : '')
@forelse ($value as $i => $s)
  <fieldset class="section">
    <legend>{{ $i + 1 }}. {{ __('admin.config.section_type.'.$s['type']) }} <code class="muted">{{ $s['id'] }}</code></legend>
    <input type="hidden" name="{{ $field }}[{{ $i }}][id]" value="{{ $s['id'] }}">
    <input type="hidden" name="{{ $field }}[{{ $i }}][type]" value="{{ $s['type'] }}">
    <div class="row">
      <div><label for="{{ $field }}-{{ $i }}-enabled">{{ __('admin.config.shown') }}</label>
        <select id="{{ $field }}-{{ $i }}-enabled" name="{{ $field }}[{{ $i }}][enabled]"><option value="1" @selected($s['enabled'])>{{ __('admin.config.yes') }}</option><option value="0" @selected(! $s['enabled'])>{{ __('admin.config.no') }}</option></select></div>
      <div><label for="{{ $field }}-{{ $i }}-start">{{ __('admin.config.show_from') }}</label>
        <input type="datetime-local" id="{{ $field }}-{{ $i }}-start" name="{{ $field }}[{{ $i }}][start_at]" value="{{ $local($s['start_at']) }}"></div>
      <div><label for="{{ $field }}-{{ $i }}-end">{{ __('admin.config.show_until') }}</label>
        <input type="datetime-local" id="{{ $field }}-{{ $i }}-end" name="{{ $field }}[{{ $i }}][end_at]" value="{{ $local($s['end_at']) }}"></div>
    </div>
    @foreach (['en', 'si', 'ta'] as $loc)
      <label for="{{ $field }}-{{ $i }}-title-{{ $loc }}">{{ __('admin.config.section_title') }} ({{ $loc }})</label>
      <input id="{{ $field }}-{{ $i }}-title-{{ $loc }}" name="{{ $field }}[{{ $i }}][title][{{ $loc }}]" lang="{{ $loc }}" maxlength="80" value="{{ $s['title'][$loc] ?? '' }}">
    @endforeach
    @if (in_array($s['type'], ['announcement', 'text', 'banner'], true))
      @foreach (['en', 'si', 'ta'] as $loc)
        <label for="{{ $field }}-{{ $i }}-body-{{ $loc }}">{{ __('admin.config.section_body') }} ({{ $loc }})</label>
        <textarea id="{{ $field }}-{{ $i }}-body-{{ $loc }}" name="{{ $field }}[{{ $i }}][body][{{ $loc }}]" lang="{{ $loc }}" rows="2" maxlength="{{ $s['type'] === 'banner' ? 160 : 300 }}">{{ $s['body'][$loc] ?? '' }}</textarea>
      @endforeach
    @endif
    @if ($s['type'] === 'announcement')
      <label for="{{ $field }}-{{ $i }}-style">{{ __('admin.config.style') }}</label>
      <select id="{{ $field }}-{{ $i }}-style" name="{{ $field }}[{{ $i }}][style]">@foreach (\App\Domain\Config\Support\HomeSections::STYLES as $st)<option value="{{ $st }}" @selected(($s['style'] ?? 'info') === $st)>{{ __('admin.config.style_'.$st) }}</option>@endforeach</select>
    @endif
    @if ($s['type'] === 'banner')
      <label for="{{ $field }}-{{ $i }}-action">{{ __('admin.config.opens') }}</label>
      <select id="{{ $field }}-{{ $i }}-action" name="{{ $field }}[{{ $i }}][action]"><option value="">—</option>@foreach ($actions as $a)<option value="{{ $a }}" @selected(($s['action'] ?? null) === $a)>{{ __('admin.config.action.'.$a) }}</option>@endforeach</select>
    @endif
    @if ($s['type'] === 'quick_actions')
      <label for="{{ $field }}-{{ $i }}-actions">{{ __('admin.config.buttons') }}</label>
      <select id="{{ $field }}-{{ $i }}-actions" name="{{ $field }}[{{ $i }}][actions][]" multiple size="6">@foreach ($actions as $a)<option value="{{ $a }}" @selected(in_array($a, $s['actions'] ?? [], true))>{{ __('admin.config.action.'.$a) }}</option>@endforeach</select>
    @endif
    @if ($s['type'] === 'category_grid')
      <label for="{{ $field }}-{{ $i }}-max">{{ __('admin.config.how_many') }} (4–12)</label>
      <input id="{{ $field }}-{{ $i }}-max" name="{{ $field }}[{{ $i }}][max]" inputmode="numeric" value="{{ $s['max'] ?? 8 }}">
    @endif
    @if ($s['type'] === 'featured')
      <div class="row">
        <div><label for="{{ $field }}-{{ $i }}-kind">{{ __('admin.config.featured_kind') }}</label>
          <select id="{{ $field }}-{{ $i }}-kind" name="{{ $field }}[{{ $i }}][kind]">@foreach (\App\Domain\Config\Support\HomeSections::FEATURED as $k)<option value="{{ $k }}" @selected(($s['kind'] ?? '') === $k)>{{ __('admin.config.featured_'.$k) }}</option>@endforeach</select></div>
        <div><label for="{{ $field }}-{{ $i }}-limit">{{ __('admin.config.how_many') }} (3–10)</label>
          <input id="{{ $field }}-{{ $i }}-limit" name="{{ $field }}[{{ $i }}][limit]" inputmode="numeric" value="{{ $s['limit'] ?? 6 }}"></div>
      </div>
    @endif
    <p>
      <button class="link" type="submit" name="op" value="up:{{ $key }}:{{ $i }}">↑ {{ __('admin.config.move_up') }}</button>
      <button class="link" type="submit" name="op" value="down:{{ $key }}:{{ $i }}">↓ {{ __('admin.config.move_down') }}</button>
      <button class="link" type="submit" name="op" value="delete:{{ $key }}:{{ $i }}">✕ {{ __('admin.config.remove') }}</button>
    </p>
  </fieldset>
@empty
  <p class="muted">{{ __('admin.empty') }}</p>
@endforelse
<div class="row">
  @foreach ($types as $type)
    <div><button class="link" type="submit" name="op" value="add:{{ $key }}:{{ $type }}">+ {{ __('admin.config.section_type.'.$type) }}</button></div>
  @endforeach
</div>
