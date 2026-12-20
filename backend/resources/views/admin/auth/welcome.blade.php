@extends('layouts.admin')
@section('title', __('admin.st_welcome_title'))
@section('content')
<div class="card">
  <h1>{{ __('admin.st_welcome_title') }}</h1>
  @if (! $valid)
    <p class="error" role="alert">{{ __('errors.staff_invite.invalid') }}</p>
  @else
    <p class="muted">{{ __('admin.st_welcome_intro', ['n' => config('ironworks.staff.min_password_length')]) }}</p>
    <form method="post" action="{{ route('admin.welcome.submit', $token) }}" novalidate>
      @csrf
      <label for="password">{{ __('admin.password') }}</label>
      <input id="password" name="password" type="password" autocomplete="new-password" required>
      <label for="password_confirmation">{{ __('admin.password_repeat') }}</label>
      <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
      @error('password')<p class="error" role="alert">{{ $message }}</p>@enderror
      <button class="primary" type="submit">{{ __('admin.continue') }}</button>
    </form>
  @endif
</div>
@endsection
