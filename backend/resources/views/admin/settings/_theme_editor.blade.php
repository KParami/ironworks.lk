{{-- Theme colours (BRAND-01/02). Every text colour must reach 4.5:1 on its background. --}}
@foreach (['light', 'dark'] as $mode)
  <fieldset>
    <legend>{{ __('admin.config.theme_'.$mode) }}</legend>
    @foreach (\App\Domain\Config\Support\ThemeTokens::PAIRS as $bg => $fg)
      @php($ratio = \App\Domain\Config\Support\Contrast::ratio($value[$mode][$bg], $value[$mode][$fg]))
      <div class="row">
        <div><label for="{{ $field }}-{{ $mode }}-{{ $bg }}">{{ __('admin.config.token.'.$bg) }}</label>
          <input type="color" id="{{ $field }}-{{ $mode }}-{{ $bg }}" name="{{ $field }}[{{ $mode }}][{{ $bg }}]" value="{{ strtolower($value[$mode][$bg]) }}"></div>
        <div><label for="{{ $field }}-{{ $mode }}-{{ $fg }}">{{ __('admin.config.token.'.$fg) }}</label>
          <input type="color" id="{{ $field }}-{{ $mode }}-{{ $fg }}" name="{{ $field }}[{{ $mode }}][{{ $fg }}]" value="{{ strtolower($value[$mode][$fg]) }}"></div>
        <div><span class="pill">{{ number_format($ratio, 1) }}:1</span> {{ $ratio >= 4.5 ? '✓ AA' : '✗ '.__('admin.config.low_contrast') }}</div>
      </div>
    @endforeach
  </fieldset>
@endforeach
