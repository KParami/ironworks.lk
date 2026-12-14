@extends('site.layout')
@section('title', __('site.email_label'))
@section('noindex', '1')
@section('content')
<div class="narrow card" id="email-result">
  <p class="{{ $ok ? 'notice' : 'error' }}" role="status">{{ $message }}</p>
  <p><a href="{{ route('site.home') }}">{{ __('site.back_home') }}</a></p>
</div>
@endsection
