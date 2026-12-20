@extends('layouts.admin')
@section('title', __('admin.st_add_title'))
@section('main_class', 'wide')
@section('content')
{{-- Add a staff member with roles (IW-138). Sent as a proposal; another security admin approves it. --}}
<p><a href="{{ route('admin.staff.index') }}">← {{ __('admin.nav.staff') }}</a></p>
<div class="card">
  <h1>{{ __('admin.st_add_title') }}</h1>
  <p class="muted">{{ __('admin.st_add_intro') }}</p>
  @error('action')<p class="error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('admin.staff.store') }}">
    @csrf
    <div class="row">
      <div><label for="name">{{ __('admin.name') }}</label><input id="name" name="name" maxlength="120" required value="{{ old('name') }}">@error('name')<p class="error">{{ $message }}</p>@enderror</div>
      <div><label for="email">{{ __('admin.email') }}</label><input id="email" name="email" type="email" maxlength="190" required value="{{ old('email') }}">@error('email')<p class="error">{{ $message }}</p>@enderror</div>
    </div>
    <h2>{{ __('admin.st_roles_pick') }}</h2>
    @error('roles')<p class="error">{{ $message }}</p>@enderror
    <div class="role-grid">
      @foreach ($roles as $r)
        @php
          $locked = $r['value'] === 'super_admin' && ! $canSuper;
        @endphp
        <label class="role-card @if ($locked) locked @endif">
          <input type="checkbox" name="roles[]" value="{{ $r['value'] }}" @checked(in_array($r['value'], (array) old('roles', []), true)) @disabled($locked)>
          <span class="rc-body"><strong>{{ __('admin.roles.'.$r['value']) }}</strong>
            <small>{{ __('admin.st_perms') }}:</small>
            <span class="rc-perms">@foreach ($r['perms'] as $p)<i>{{ __('admin.perm.'.str_replace('.', '_', $p)) }}</i>@endforeach</span>
            @if ($locked)<em>{{ __('errors.staff_change.not_allowed') }}</em>@endif</span>
        </label>
      @endforeach
    </div>
    <label for="reason">{{ __('admin.reason') }}</label>
    <textarea id="reason" name="reason" rows="3" minlength="10" maxlength="500" required>{{ old('reason') }}</textarea>
    @error('reason')<p class="error">{{ $message }}</p>@enderror
    <p class="muted">{{ __('admin.two_person_rule') }}</p>
    <button class="primary" type="submit">{{ __('admin.send_for_approval') }}</button>
  </form>
</div>
@endsection
