@extends('layouts.admin')
@section('title', __('admin.dashboard'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.welcome', ['name' => $staff->name]) }}</h1>
@if ($staff->is_break_glass)<p class="error" role="alert">{{ __('admin.break_glass_notice') }}</p>@endif
{{-- Counts that need attention (IW-050s). Numbers only; each one links to its queue for staff who can act on it. --}}
<div class="kpis">
  @if ($pendingForMe > 0)<a class="kpi hot" href="{{ route('admin.approvals.index') }}" id="kpi-approvals"><span>{{ __('admin.kpi.approvals') }}</span><strong>{{ $pendingForMe }}</strong></a>@endif
  @foreach ($kpis as [$key, $label, $n, $href])
    @if ($href)<a class="kpi{{ in_array($key, ['verification', 'safety', 'support', 'invoices'], true) && $n > 0 ? ' hot' : '' }}" href="{{ $href }}" id="kpi-{{ $key }}">@else<div class="kpi" id="kpi-{{ $key }}">@endif
      <span>{{ $label }}</span><strong>{{ number_format($n) }}</strong>
    @if ($href)</a>@else</div>@endif
  @endforeach
</div>
<div class="dash">
  <section class="card" aria-labelledby="chart-title">
    <h2 id="chart-title">{{ __('admin.kpi.chart_title') }}</h2>
    @php($max = max(1, max(array_column($days, 'n'))))
    <div class="chart" role="img" aria-label="{{ __('admin.kpi.chart_title') }}">
      @foreach ($days as $d)
        <div class="bar"><b>{{ $d['n'] }}</b><i class="h{{ (int) (round(15 * $d['n'] / $max) * 5) }}"></i><small>{{ $d['label'] }}</small></div>
      @endforeach
    </div>
  </section>
  <section class="card" aria-labelledby="me-title">
    <h2 id="me-title">{{ __('admin.kpi.you') }}</h2>
    <p>{{ __('admin.your_roles') }}:
      @forelse ($roles as $role)<span class="pill">{{ __('admin.roles.'.$role) }}</span>
      @empty <span class="muted">{{ __('admin.no_roles') }}</span>
      @endforelse
    </p>
    <p>{{ __('admin.recovery_left', ['count' => $recoveryLeft]) }}</p>
    <p><a href="{{ route('admin.security') }}">{{ __('admin.my_security') }} →</a></p>
  </section>
</div>
@endsection
