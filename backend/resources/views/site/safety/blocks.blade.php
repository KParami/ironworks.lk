@extends('site.layout')
@section('title', __('site.sf_blocked_accounts'))
@section('noindex', '1')
@section('content')
@if ($biz ?? false)<nav class="bz-nav"><a href="{{ route('site.portal.home') }}">← {{ __('site.pt_title') }}</a></nav>@endif
<h1>{{ __('site.sf_blocked_accounts') }}</h1>
<p class="muted">{{ __('site.sf_block_help') }}</p>
@if ($items === [])
  <p class="card">{{ __('site.sf_no_blocks') }}</p>
@else
  @foreach ($items as $b)
    <div class="card">
      <strong>{{ $b['name'] }}</strong>
      <form method="post" action="{{ route(($biz ?? false) ? 'site.biz.safety.unblock' : 'site.safety.unblock', $b['actor_id']) }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.sf_unblock') }}</button></form>
    </div>
  @endforeach
@endif
@endsection
