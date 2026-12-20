@extends('layouts.admin')
@section('title', $member->name)
@section('main_class', 'wide')
@section('content')
<div class="card">
  <h1>{{ $member->name }}</h1>
  <p>{{ $member->email }} · {{ __('admin.state.'.$member->status) }} · MFA {{ $member->hasMfa() ? '✓' : '—' }}</p>
  <p>{{ __('admin.your_roles') }}:
    @forelse ($roles as $role)<span class="pill">{{ __('admin.roles.'.$role) }}</span>@empty<span class="muted">{{ __('admin.no_roles') }}</span>@endforelse
  </p>
</div>

@if (session('invite_link'))
<div class="card invite-once" role="status">
  <h2>{{ __('admin.st_link_title') }}</h2>
  <p>{{ __('admin.st_link_once', ['h' => \App\Domain\Staff\Services\StaffInviteService::HOURS]) }}</p>
  <p><code class="key">{{ session('invite_link') }}</code></p>
</div>
@endif
@if (! $isSelf && $member->last_login_at === null && $member->status === 'active' && auth('staff')->user()->hasPermission(\App\Domain\Staff\Support\StaffPermission::StaffRolesPropose))
<div class="card">
  <h2>{{ __('admin.st_link_btn') }}</h2>
  <p class="muted">{{ __('admin.st_link_help') }}</p>
  @error('action')<p class="error">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('admin.staff.invite', $member->id) }}">@csrf <button class="primary" type="submit">{{ __('admin.st_link_btn') }}</button></form>
</div>
@endif
@if ($pending->isNotEmpty())
<div class="card">
  <h2>{{ __('admin.pending_changes') }}</h2>
  <ul>@foreach ($pending as $p)<li>{{ __('admin.change.'.$p->payload['action'], ['role' => __('admin.roles.'.$p->payload['role'])]) }} — {{ $p->reason }}</li>@endforeach</ul>
</div>
@endif

@if (auth('staff')->user()->hasPermission(\App\Domain\Staff\Support\StaffPermission::StaffRolesPropose))
<div class="card">
  <h2>{{ __('admin.propose_role_change') }}</h2>
  @if ($isSelf)
    <p class="muted">{{ __('errors.staff_change.self') }}</p>
  @else
  <p class="muted">{{ __('admin.two_person_rule') }}</p>
  <form method="post" action="{{ route('admin.staff.role-changes', $member->id) }}">
    @csrf
    <div class="row">
      <div><label for="action">{{ __('admin.action') }}</label>
        <select id="action" name="action"><option value="grant">{{ __('admin.grant') }}</option><option value="revoke">{{ __('admin.revoke') }}</option></select></div>
      <div><label for="role">{{ __('admin.role') }}</label>
        <select id="role" name="role">@foreach ($allRoles as $r)<option value="{{ $r }}">{{ __('admin.roles.'.$r) }}</option>@endforeach</select></div>
    </div>
    <label for="reason">{{ __('admin.reason') }}</label>
    <textarea id="reason" name="reason" rows="3" minlength="10" maxlength="500" required>{{ old('reason') }}</textarea>
    @error('reason')<p class="error">{{ $message }}</p>@enderror
    <button class="primary" type="submit">{{ __('admin.send_for_approval') }}</button>
  </form>
  @endif
</div>
@endif
@endsection
