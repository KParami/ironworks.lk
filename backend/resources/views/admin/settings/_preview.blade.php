{{-- Preview at 360 px of the draft's theme and home sections, both modes and light/dark (BRAND-02, BRAND-05).
     Colours are validated #RRGGBB values; they are placed in a nonce'd style block (admin CSP). --}}
@php($theme = $values['theme'] ?? \App\Domain\Config\Support\ThemeTokens::defaults())
@php($valid = \App\Domain\Config\Support\ThemeTokens::validate($theme)['ok'])
@if ($valid)
<style nonce="{{ $cspNonce ?? '' }}">
@foreach (['light', 'dark'] as $m)
  .pv-{{ $m }} { background: {{ $theme[$m]['background'] }}; color: {{ $theme[$m]['on_background'] }}; }
  .pv-{{ $m }} .pv-bar { background: {{ $theme[$m]['primary'] }}; color: {{ $theme[$m]['on_primary'] }}; }
  .pv-{{ $m }} .pv-card { background: {{ $theme[$m]['surface'] }}; color: {{ $theme[$m]['on_surface'] }}; }
  .pv-{{ $m }} .pv-btn { background: {{ $theme[$m]['secondary'] }}; color: {{ $theme[$m]['on_secondary'] }}; }
@endforeach
  .pv-wrap { display:flex; gap:16px; flex-wrap:wrap; }
  .pv { width:360px; border:1px solid var(--line); border-radius:16px; overflow:hidden; }
  .pv-bar { padding:10px 12px; font-weight:700; }
  .pv-card { margin:8px; padding:10px; border-radius:10px; }
  .pv-btn { display:inline-block; margin:4px 4px 0 0; padding:6px 10px; border-radius:8px; font-size:.9rem; }
</style>
<div class="card">
  <h2>{{ __('admin.config.preview') }}</h2>
  <div class="pv-wrap">
  @foreach (['customer', 'provider'] as $aud)
    @foreach (['light', 'dark'] as $m)
      <div class="pv pv-{{ $m }}" lang="{{ app()->getLocale() }}">
        <div class="pv-bar">IRONWORKS.LK · {{ __('admin.config.audience_'.$aud) }} · {{ __('admin.config.theme_'.$m) }}</div>
        @foreach (\App\Domain\Config\Support\HomeSections::visible($values['home.'.$aud] ?? []) as $s)
          @php($loc = app()->getLocale())
          <div class="pv-card">
            <strong>{{ $s['title'][$loc] !== '' ? $s['title'][$loc] : $s['title']['en'] }}</strong>
            @if (isset($s['body']))<div>{{ $s['body'][$loc] !== '' ? $s['body'][$loc] : $s['body']['en'] }}</div>@endif
            @if (isset($s['actions']))@foreach ($s['actions'] as $a)<span class="pv-btn">{{ __('admin.config.action.'.$a) }}</span>@endforeach @endif
            @if ($s['type'] === 'category_grid' || $s['type'] === 'featured')<div class="muted">{{ __('admin.config.data_later') }}</div>@endif
          </div>
        @endforeach
      </div>
    @endforeach
  @endforeach
  </div>
</div>
@endif
