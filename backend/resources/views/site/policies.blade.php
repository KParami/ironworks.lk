@extends('site.layout')
@section('title', __('site.policies_title'))
@section('content')
<h1>{{ __('site.policies_title') }}</h1>
<p>{{ __('site.policies_intro') }}</p>
@if ($errors->any())@foreach ($errors->all() as $e)<p class="error" role="alert">{{ $e }}</p>@endforeach @endif
@foreach ($docs as $d)
  <section class="card">
    <h2>{{ $d['title'] }}</h2>
    <p><a href="{{ route('site.legal', $d['kind']) }}" target="_blank" rel="noopener">{{ __('site.policy_read') }}</a></p>
    <form method="post" action="{{ route('site.policies.accept') }}">@csrf
      <input type="hidden" name="kind" value="{{ $d['kind'] }}"><input type="hidden" name="version" value="{{ $d['version'] }}">
      <button class="primary" type="submit">{{ __('site.policy_accept') }}</button>
    </form>
  </section>
@endforeach
@endsection
