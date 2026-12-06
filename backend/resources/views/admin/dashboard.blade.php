@extends('layouts.admin')
@section('title', __('admin.dashboard'))
@section('content')
<div class="card">
  <h1>{{ __('admin.welcome', ['name' => $staff->name]) }}</h1>
  <p>{{ __('admin.your_roles') }}:
    @forelse ($roles as $role){{ __('admin.roles.'.$role) }}@if (! $loop->last), @endif
    @empty <span class="muted">{{ __('admin.no_roles') }}</span>
    @endforelse
  </p>
  @if ($staff->is_break_glass)<p class="error" role="alert">{{ __('admin.break_glass_notice') }}</p>@endif
  @if ($pendingForMe > 0)<p><a href="{{ route('admin.approvals.index') }}">{{ __('admin.pending_count', ['count' => $pendingForMe]) }}</a></p>@endif
  <p class="muted">{{ __('admin.coming_soon') }}</p>
</div>
<div class="card">
  <p>{{ __('admin.recovery_left', ['count' => $recoveryLeft]) }}</p>
  <p><a href="{{ route('admin.security') }}">{{ __('admin.my_security') }}</a></p>
</div>
@endsection
