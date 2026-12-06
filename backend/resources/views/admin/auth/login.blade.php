@extends('layouts.admin')
@section('title', __('admin.sign_in'))
@section('content')
<div class="card">
  <h1>{{ __('admin.sign_in') }}</h1>
  <p class="muted">{{ __('admin.staff_only') }}</p>
  <form method="post" action="{{ route('admin.login.submit', ['lang' => app()->getLocale()]) }}" novalidate>
    @csrf
    <label for="email">{{ __('admin.email') }}</label>
    <input id="email" name="email" type="email" autocomplete="username" required value="{{ old('email') }}">
    <label for="password">{{ __('admin.password') }}</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
    <button class="primary" type="submit">{{ __('admin.continue') }}</button>
  </form>
</div>
@endsection
