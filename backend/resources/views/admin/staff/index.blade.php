@extends('layouts.admin')
@section('title', __('admin.nav.staff'))
@section('main_class', 'wide')
@section('content')
<div class="card">
  <div class="row-between"><h1>{{ __('admin.nav.staff') }}</h1>
    @if (auth('staff')->user()->hasPermission(\App\Domain\Staff\Support\StaffPermission::StaffRolesPropose))<a class="btn-primary" href="{{ route('admin.staff.create') }}" id="add-staff">+ {{ __('admin.st_add_title') }}</a>@endif</div>
  <form method="get" action="{{ route('admin.staff.index') }}" class="row">
    <div><label for="q">{{ __('admin.search') }}</label><input id="q" name="q" value="{{ $q }}" maxlength="80"></div>
    <div><button class="primary" type="submit">{{ __('admin.search') }}</button></div>
  </form>
</div>
@if ($staff->isEmpty())
  <p class="muted">{{ __('admin.empty') }}</p>
@else
<table>
  <thead><tr><th>{{ __('admin.name') }}</th><th>{{ __('admin.email') }}</th><th>{{ __('admin.your_roles') }}</th><th>{{ __('admin.status') }}</th><th>MFA</th><th>{{ __('admin.last_login') }}</th></tr></thead>
  <tbody>
  @foreach ($staff as $s)
    <tr>
      <td><a href="{{ route('admin.staff.show', $s->id) }}">{{ $s->name }}</a>@if ($s->is_break_glass) <span class="pill">break-glass</span>@endif</td>
      <td>{{ $s->email }}</td>
      <td>@foreach ($s->roleAssignments as $r)<span class="pill">{{ __('admin.roles.'.$r->role) }}</span>@endforeach</td>
      <td>{{ __('admin.state.'.$s->status) }}</td>
      <td>{{ $s->hasMfa() ? '✓' : '—' }}</td>
      <td>{{ $s->last_login_at?->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') ?? '—' }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $staff])
@endif
@endsection
