@extends('site.layout')
@section('title', $r['number'])
@section('noindex', '1')
@section('content')
@php($M = \App\Support\Money::class)
<p><a href="{{ route('site.labour.mine') }}">← {{ __('site.lab_my') }}</a></p>
<div class="card">
  <h1>{{ $r['title'] }}</h1>
  <p class="muted">{{ $r['number'] }} · <strong>{{ __('site.lab_status_'.$r['status']) }}</strong></p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if ($r['hidden_reason'])<p class="error">{{ __('site.lab_hidden', ['reason' => $r['hidden_reason']]) }}</p>@endif
  <ul>
    <li>@foreach ($r['positions'] as $p){{ $p['title'] }} × {{ $p['quantity'] }}@if (! $loop->last) · @endif @endforeach</li>
    <li>{{ $r['start_date'] }} → {{ $r['end_date'] }} · {{ $r['hours'] }}</li>
    <li>{{ $r['district']['name'] }}@if ($r['area']) · {{ $r['area'] }}@endif</li>
    <li id="extras">@if ($r['urgent'])<strong>{{ __('site.lab_urgent') }}</strong> · @endif{{ __('site.lab_shift_'.$r['shift']) }}@if ($r['long_term']) · {{ __('site.lab_long_term') }}@endif @foreach ($r['provides'] as $p) · {{ __('site.lab_prov_'.$p) }}@endforeach</li>
    @if ($r['qualifications'])<li>{{ __('site.lab_qualifications') }}: {{ $r['qualifications'] }}</li>@endif
  </ul>
  <p class="prewrap">{{ $r['description'] }}</p>
  @php($hired = collect($offers)->contains('status', 'accepted'))
  @if ($r['status'] === 'open' && $hired)
    <div class="notice" id="partly-filled">
      <p>{{ __('site.lab_partly_filled') }}</p>
      <form method="post" action="{{ route('site.labour.finish', $r['id']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.lab_finish') }}</button></form>
    </div>
  @endif
  @if ($r['status'] === 'awarded' || $hired)<p><a class="btn" href="{{ route('site.labour.work', $r['id']) }}">{{ __('site.lab_work') }}</a></p>@endif
  @if ($r['status'] === 'open' && ! $hired)
    <form method="post" action="{{ route('site.labour.cancel', $r['id']) }}">@csrf <button class="link" type="submit">{{ __('site.cancel_request') }}</button></form>
  @endif
  <p class="muted">{{ __('site.lab_pay_note') }}</p>
</div>

<h2>{{ __('site.lab_offers') }}</h2>
@forelse ($offers as $o)
  <article class="card" id="offer-{{ $o['id'] }}">
    <h3>{{ $o['provider']['name'] }}</h3>
    @if ($o['provider']['verification'])<p class="muted">{{ __('site.lab_checked') }}</p>@endif
    <p><strong>{{ __('site.lab_ostatus_'.$o['status']) }}</strong></p>
    <ul>
      @foreach ($o['workers'] as $w)
        <li>{{ $w['name'] }} — {{ $w['skill_title'] }}@if ($w['experience_years'] !== null) · {{ trans_choice('site.lab_years', $w['experience_years'], ['n' => $w['experience_years']]) }}@endif · LKR {{ $M::format($w['day_rate']) }}
          @if (($w['certificates'] ?? []) !== [])
            <br><span class="muted" id="certs-{{ $w['worker_id'] }}">{{ __('site.lab_certs_stated') }}: @foreach ($w['certificates'] as $c){{ $c['name'] }}@if ($c['issuer']) ({{ $c['issuer'] }})@endif @if ($c['expired'])— {{ __('site.lab_cert_expired') }}@endif @if (! $loop->last), @endif @endforeach</span>
          @endif
        </li>
      @endforeach
    </ul>
    <p>{{ __('site.lab_per_day') }}: LKR {{ $M::format($o['day_total']) }} · <strong>{{ __('site.lab_total_all_days') }}: LKR {{ $M::format($o['total']) }}</strong></p>
    @if ($o['terms'])<p class="prewrap">{{ $o['terms'] }}</p>@endif
    <p class="muted">{{ __('site.valid_until', ['date' => $o['valid_until']]) }}</p>
    @if ($r['status'] === 'open' && $o['status'] === 'active')
      <form method="post" action="{{ route('site.labour.offer', [$o['id'], 'accept']) }}">@csrf
        <p class="muted">{{ __('site.lab_accept_note') }}</p>
        <label><input type="checkbox" name="keep_open" value="1"> {{ __('site.lab_keep_open') }}</label>
        <button class="btn" type="submit">{{ __('site.lab_accept') }}</button>
      </form>
    @endif
    <p><a href="{{ route('site.labour.show', [$r['id'], 'offer' => $o['id']]) }}#messages">{{ __('site.messages') }}</a></p>
  </article>
@empty
  <p class="card">{{ __('site.lab_no_offers') }}</p>
@endforelse

@if ($thread)
  <div class="card" id="messages">
    <h2>{{ __('site.messages') }} — {{ $thread['provider']['name'] }}</h2>
    <p class="muted">{{ __('site.messages_private') }}</p>
    @forelse ($messages as $m)
      <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $thread['provider']['name'] }}</strong>
        · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
    @empty
      <p>{{ __('site.no_messages') }}</p>
    @endforelse
    <form method="post" action="{{ route('site.labour.offer', [$thread['id'], 'message']) }}">@csrf
      <label for="body">{{ __('site.write_message') }}</label>
      <textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
      <button class="btn" type="submit">{{ __('site.send') }}</button>
    </form>
  </div>
  @include('site.safety._conversation', ['kind' => 'labour_offer', 'id' => $thread['id']])
@endif
@endsection
