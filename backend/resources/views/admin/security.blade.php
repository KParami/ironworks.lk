@extends('layouts.admin')
@section('title', __('admin.my_security'))
@section('content')
<div class="card">
  <h1>{{ __('admin.my_security') }}</h1>
  <p>{{ __('admin.recovery_left', ['count' => $recoveryLeft]) }}</p>
  <form method="post" action="{{ route('admin.security.recovery-codes') }}">
    @csrf
    <p class="muted">{{ __('admin.regenerate_warning') }}</p>
    <button class="primary" type="submit">{{ __('admin.regenerate') }}</button>
  </form>
</div>
@endsection
