@extends('layouts.admin')
@section('title', __('admin.step_up_title'))
@section('content')
<div class="card">
  <h1>{{ __('admin.step_up_title') }}</h1>
  <p>{{ __('admin.step_up_intro') }}</p>
  <form method="post" action="{{ route('admin.step-up.submit', ['lang' => app()->getLocale()]) }}">
    @csrf
    <label for="code">{{ __('admin.mfa_code') }}</label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
    @error('code')<p class="error" role="alert">{{ $message }}</p>@enderror
    <button class="primary" type="submit">{{ __('admin.continue') }}</button>
  </form>
</div>
@endsection
