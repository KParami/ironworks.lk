@extends('layouts.admin')
@section('title', __('admin.recovery_title'))
@section('content')
<div class="card">
  <h1>{{ __('admin.recovery_title') }}</h1>
  <p>{{ __('admin.recovery_intro') }}</p>
  <ul class="codes">
    @foreach ($codes as $code)<li>{{ $code }}</li>@endforeach
  </ul>
  <p class="muted">{{ __('admin.recovery_once') }}</p>
  <p><a href="{{ route('admin.dashboard') }}">{{ __('admin.saved_continue') }}</a></p>
</div>
@endsection
