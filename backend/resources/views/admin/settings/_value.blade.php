{{-- Read-only display of one typed value. --}}
@if ($def->type === 'bool')
  {{ $value ? __('admin.config.yes') : __('admin.config.no') }}
@elseif ($def->type === 'districts')
  {{ count($value) }}/25: @foreach ($value as $c){{ \App\Domain\Geo\Support\SriLankaGeo::DISTRICTS[$c][app()->getLocale()] ?? $c }}@if (! $loop->last), @endif @endforeach
@elseif ($def->type === 'kinds')
  {{ count($value) }}: @foreach ($value as $k){{ __('admin.notify.kinds.'.$k) }}@if (! $loop->last), @endif @endforeach
@elseif ($def->type === 'theme')
  @foreach (['light', 'dark'] as $m)<div><span class="pill">{{ __('admin.config.theme_'.$m) }}</span> @foreach ($value[$m] as $tok => $hex)<code>{{ $hex }}</code> @endforeach</div>@endforeach
@elseif ($def->type === 'home')
  <ol>@foreach ($value as $s)<li>{{ __('admin.config.section_type.'.$s['type']) }}: {{ $s['title']['en'] !== '' ? $s['title']['en'] : $s['id'] }}@if (! $s['enabled']) <span class="pill">{{ __('admin.config.hidden') }}</span>@endif</li>@endforeach</ol>
@elseif ($def->type === 'module')
  {{ __('admin.config.audience_customer') }}: {{ $value['customer'] ? __('admin.config.yes') : __('admin.config.no') }} ·
  {{ __('admin.config.audience_provider') }}: {{ $value['provider'] ? __('admin.config.yes') : __('admin.config.no') }} ·
  {{ __('admin.config.min_app_version') }}: {{ $value['min_app_version'] }}
@elseif ($def->type === 'localized')
  @foreach (['en', 'si', 'ta'] as $loc)<div lang="{{ $loc }}"><span class="pill">{{ $loc }}</span> {{ $value[$loc] !== '' ? $value[$loc] : '—' }}</div>@endforeach
@else
  {{ $value === '' ? '—' : $value }}
@endif
