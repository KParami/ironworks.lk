@extends('layouts.admin')
@section('title', __('admin.mfa_title'))
@section('content')
<div class="card">
  <h1>{{ __('admin.mfa_title') }}</h1>
  <p>{{ __('admin.mfa_intro') }}</p>
  <form method="post" action="{{ route('admin.mfa.submit', ['lang' => app()->getLocale()]) }}">
    @csrf
    <label for="code">{{ __('admin.mfa_code') }}</label>
    <input id="code" name="code" autocomplete="one-time-code" maxlength="20" required autofocus>
    @error('code')<p class="error" role="alert">{{ $message }}</p>@enderror
    <p class="muted">{{ __('admin.mfa_recovery_hint') }}</p>
    <button class="primary" type="submit">{{ __('admin.continue') }}</button>
  </form>
</div>
@endsection
