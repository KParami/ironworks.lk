@extends('layouts.admin')
@section('title', __('admin.mfa_setup_title'))
@section('content')
<div class="card">
  <h1>{{ __('admin.mfa_setup_title') }}</h1>
  <p>{{ __('admin.mfa_setup_intro') }}</p>
  <p>{{ __('admin.mfa_setup_key') }}</p>
  <p><code class="key">{{ implode(' ', $secretGroups) }}</code></p>
  <p class="muted">{{ __('admin.mfa_setup_settings') }}</p>
  <details><summary>{{ __('admin.mfa_setup_link') }}</summary><p><code>{{ $uri }}</code></p></details>
  <form method="post" action="{{ route('admin.mfa.setup.submit', ['lang' => app()->getLocale()]) }}">
    @csrf
    <label for="code">{{ __('admin.mfa_code') }}</label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
    @error('code')<p class="error" role="alert">{{ $message }}</p>@enderror
    <button class="primary" type="submit">{{ __('admin.mfa_confirm') }}</button>
  </form>
</div>
@endsection
