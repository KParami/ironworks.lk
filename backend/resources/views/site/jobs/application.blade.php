@extends('site.layout')
@section('title', $a['number'])
@section('noindex', '1')
@section('content')
@php($open = in_array($a['status'], ['submitted', 'viewed', 'shortlisted', 'interview', 'offer'], true))
<p><a href="{{ route('site.jobs.mine') }}">← {{ __('site.jb_my') }}</a></p>
<div class="card">
  <h1>{{ $a['vacancy']['title'] }}</h1>
  <p class="muted">{{ $a['number'] }} · {{ $a['vacancy']['town'] }} · {{ $a['vacancy']['employer'] }} · <strong id="status">{{ __('site.jb_st_'.$a['status']) }}</strong></p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <h2>{{ __('site.jb_shared') }}</h2>
  <ul>
    @foreach ($a['shared'] as $k => $val)
      <li>{{ $k === 'headline' ? __('site.jb_headline') : __('site.jb_f_'.$k) }}: {{ is_array($val) ? collect($val)->map(fn ($x) => is_array($x) ? ($x['title'] ?? $x['code'] ?? '') : $x)->join(', ') : $val }}</li>
    @endforeach
  </ul>
  @if ($open)
    @if ($a['status'] === 'offer')
      <form method="post" action="{{ route('site.jobs.act', [$a['id'], 'accept']) }}" class="inline">@csrf <button class="btn" type="submit">{{ __('site.jb_accept') }}</button></form>
      <form method="post" action="{{ route('site.jobs.act', [$a['id'], 'decline']) }}" class="inline">@csrf <button class="btn secondary" type="submit">{{ __('site.jb_decline') }}</button></form>
    @else
      <form method="post" action="{{ route('site.jobs.act', [$a['id'], 'withdraw']) }}">@csrf <button class="link" type="submit">{{ __('site.jb_withdraw') }}</button></form>
    @endif
  @endif
</div>
<div class="card" id="timeline">
  <h2>{{ __('site.jb_timeline') }}</h2>
  <ul>
    @foreach ($a['timeline'] as $e)
      <li>{{ \Illuminate\Support\Carbon::parse($e['at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }} · <strong>{{ __('site.jb_st_'.$e['status']) }}</strong>@if ($e['note'])<br><span class="prewrap">{{ $e['note'] }}</span>@endif</li>
    @endforeach
  </ul>
</div>
<div class="card" id="messages">
  <h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $a['vacancy']['employer'] }}</strong>
      · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  @if ($open)
    <form method="post" action="{{ route('site.jobs.act', [$a['id'], 'message']) }}">@csrf
      <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
      <button class="btn" type="submit">{{ __('site.send') }}</button>
    </form>
  @endif
</div>
@include('site.safety._conversation', ['kind' => 'job_application', 'id' => $a['id']])
@endsection
