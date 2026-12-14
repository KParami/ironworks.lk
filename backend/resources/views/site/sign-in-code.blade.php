@extends('site.layout')
@section('title', __('site.enter_code'))
@section('noindex', '1')
@section('content')
<div class="auth">
<div class="auth-form">
  <h1>{{ __('site.enter_code') }}</h1>
  <p>{{ __('site.code_sent', ['phone' => $phone]) }}</p>
  <form method="post" action="{{ route('site.sign-in.verify') }}">@csrf
    <label for="code">{{ __('site.code') }}</label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" required>
    @error('code')<p class="error" role="alert">{{ $message }}</p>@enderror
    <button class="btn" type="submit">{{ __('site.continue') }}</button>
  </form>
  <p><a href="{{ route('site.sign-in') }}">{{ __('site.change_number') }}</a></p>
</div>
@include('site.partials.auth-side')
</div>
@endsection
