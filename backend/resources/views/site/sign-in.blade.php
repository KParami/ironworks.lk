@extends('site.layout')
@section('title', __('site.sign_in'))
@section('noindex', '1')
@section('content')
<div class="auth">
<div class="auth-form">
  <h1>{{ __('site.sign_in') }}</h1>
  <p>{{ __('site.sign_in_intro') }}</p>
  <form method="post" action="{{ route('site.sign-in.request') }}">@csrf
    <label for="phone">{{ __('site.phone') }}</label>
    <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="07X XXX XXXX" value="{{ old('phone') }}" maxlength="20" required>
    @error('phone')<p class="error" role="alert">{{ $message }}</p>@enderror
    <button class="btn" type="submit">{{ __('site.send_code') }}</button>
  </form>
  <p class="muted">{{ __('site.sign_in_terms') }}</p>
</div>
@include('site.partials.auth-side')
</div>
@endsection
