@extends('site.layout')
@section('title', $r['title'])
@section('noindex', '1')
@section('content')
<p><a href="{{ route('site.requests.index') }}">← {{ __('site.my_requests') }}</a></p>
<div class="card">
  <h1>{{ $r['title'] }}</h1>
  <p class="muted">{{ $r['number'] }} · {{ $r['category_title'] }} · {{ $r['district']['name'] }}@if ($r['area']) · {{ $r['area'] }}@endif · <strong>{{ __('site.rstatus_'.$r['status']) }}</strong></p>
  @if ($r['hidden_reason'])<p class="notice">{{ __('site.hidden_by_team', ['reason' => $r['hidden_reason']]) }}</p>@endif
  <p class="prewrap" lang="{{ $r['source_locale'] }}">{{ $r['description'] }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if (in_array($r['status'], ['open', 'closed'], true))
    <form method="post" action="{{ route('site.requests.cancel', $r['id']) }}">@csrf <button class="link" type="submit">{{ __('site.cancel_request') }}</button></form>
  @endif
  @if ($r['status'] === 'awarded' && $r['completed_at'] === null)
    <form method="post" action="{{ route('site.requests.complete', $r['id']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.mark_completed') }}</button></form>
  @endif
</div>
@if ($r['completed_at'] !== null)
  <div class="card">
    <h2>{{ __('site.your_review') }}</h2>
    @if ($review)
      <p>{{ str_repeat('★', $review['rating']) }}{{ str_repeat('☆', 5 - $review['rating']) }}</p>
      @if ($review['body'])<p class="prewrap">{{ $review['body'] }}</p>@endif
      @if ($review['reply'])<p class="muted prewrap">{{ __('site.provider_reply') }}: {{ $review['reply'] }}</p>@endif
    @else
      <form method="post" action="{{ route('site.requests.review', $r['id']) }}">@csrf
        <label for="rating">{{ __('site.rating') }}</label>
        <select id="rating" name="rating" required>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}">{{ str_repeat('★', $i) }} ({{ $i }})</option>@endfor</select>
        <label for="rbody">{{ __('site.review_text') }}</label>
        <textarea id="rbody" name="body" rows="3" maxlength="1000"></textarea>
        @error('body')<p class="error">{{ $message }}</p>@enderror
        <button class="btn" type="submit">{{ __('site.send_review') }}</button>
      </form>
    @endif
  </div>
@endif
<h2>{{ __('site.quotes_title') }}</h2>
@if ($quotes === [])
  <p class="card">{{ __('site.no_quotes_yet') }}</p>
@else
  <div class="grid">
  @foreach ($quotes as $q)
    <article class="card">
      <h2>@if ($q['provider']['profile_id'])<a href="{{ route('site.provider', $q['provider']['profile_id']) }}">{{ $q['provider']['name'] }}</a>@else{{ $q['provider']['name'] }}@endif</h2>
      <p><strong>LKR {{ \App\Support\Money::format($q['amount']) }}</strong> — {{ __('site.qbasis_'.$q['price_basis'], ['unit' => $q['unit']]) }}</p>
      <p class="muted">{{ __('site.includes_'.$q['includes']) }}@if ($q['start_in_days'] !== null) · {{ __('site.start_in', ['n' => $q['start_in_days']]) }}@endif @if ($q['duration_days'] !== null) · {{ __('site.duration', ['n' => $q['duration_days']]) }}@endif</p>
      <p class="prewrap">{{ $q['message'] }}</p>
      <p class="muted">{{ __('site.valid_until', ['date' => $q['valid_until']]) }}@if ($q['version'] > 1) · {{ __('site.revised', ['n' => $q['version']]) }}@endif · {{ __('site.qstatus_'.$q['status']) }}</p>
      <p><a href="{{ route('site.quotes.thread', $q['id']) }}">{{ __('site.messages') }}@if ($q['unread'] > 0) ({{ __('site.unread', ['n' => $q['unread']]) }})@endif</a></p>
      @if ($q['status'] === 'active' && in_array($r['status'], ['open', 'closed'], true))
        <form method="post" action="{{ route('site.quotes.accept', $q['id']) }}">@csrf <button class="btn" type="submit">{{ __('site.accept_quote') }}</button></form>
      @endif
    </article>
  @endforeach
  </div>
@endif
@endsection
