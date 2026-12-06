{{-- Read-only display of one typed value. --}}
@if ($def->type === 'bool')
  {{ $value ? __('admin.config.yes') : __('admin.config.no') }}
@elseif ($def->type === 'localized')
  @foreach (['en', 'si', 'ta'] as $loc)<div lang="{{ $loc }}"><span class="pill">{{ $loc }}</span> {{ $value[$loc] !== '' ? $value[$loc] : '—' }}</div>@endforeach
@else
  {{ $value === '' ? '—' : $value }}
@endif
