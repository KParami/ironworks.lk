{{-- Read-only display of one typed value. --}}
@if ($def->type === 'bool')
  {{ $value ? __('admin.config.yes') : __('admin.config.no') }}
@elseif ($def->type === 'module')
  {{ __('admin.config.audience_customer') }}: {{ $value['customer'] ? __('admin.config.yes') : __('admin.config.no') }} ·
  {{ __('admin.config.audience_provider') }}: {{ $value['provider'] ? __('admin.config.yes') : __('admin.config.no') }} ·
  {{ __('admin.config.min_app_version') }}: {{ $value['min_app_version'] }}
@elseif ($def->type === 'localized')
  @foreach (['en', 'si', 'ta'] as $loc)<div lang="{{ $loc }}"><span class="pill">{{ $loc }}</span> {{ $value[$loc] !== '' ? $value[$loc] : '—' }}</div>@endforeach
@else
  {{ $value === '' ? '—' : $value }}
@endif
