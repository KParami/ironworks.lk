@extends('site.layout')
@section('title', $l['number'])
@section('noindex', '1')
@section('content')
@include('site.business.pr._nav')
@php($t = fn ($v) => \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Colombo')->format('Y-m-d H:i'))
<div class="card">
  <p class="muted">{{ $l['number'] }} · <a href="{{ route('site.biz.pr.inquiry', $inquiryId) }}">{{ __('site.prw_inquiries') }}</a></p>
  <h1>{{ $l['listing']['title'] }} <span class="pill">{{ __('site.ls_status_'.$l['status']) }}</span></h1>
  <p>{{ $l['other_party'] }} · {{ $l['start_date'] }} → {{ $l['end_date'] }} · {{ __('site.ls_terms_version', ['v' => $l['terms_version']]) }}</p>
  <p class="muted">{{ __('site.ls_not_agreement') }}</p>
  @include('site.property._offer_terms', ['o' => $l['offer']])
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <div class="bz-actions">
    @if ($l['status'] === 'accepted')
      <form method="post" action="{{ route('site.biz.pr.lease.act', [$l['id'], 'confirm']) }}">@csrf <button class="btn" type="submit">{{ __('site.prw_confirm_lease') }}</button></form>
      <form method="post" action="{{ route('site.biz.pr.lease.act', [$l['id'], 'decline']) }}">@csrf <input name="reason" required maxlength="300" placeholder="{{ __('site.hw_reason') }}" aria-label="{{ __('site.hw_reason') }}"><button class="btn secondary" type="submit">{{ __('site.hw_decline') }}</button></form>
    @endif
    @if (in_array($l['status'], ['accepted', 'confirmed'], true))
      <form method="post" action="{{ route('site.biz.pr.lease.act', [$l['id'], 'cancel']) }}">@csrf <input name="reason" required maxlength="300" placeholder="{{ __('site.hw_reason') }}" aria-label="{{ __('site.hw_reason') }}"><button class="link" type="submit">{{ __('site.ls_cancel') }}</button></form>
    @endif
  </div>
</div>
<div class="card" id="lease-records"><h2>{{ __('site.ls_records') }}</h2>
  <p class="muted">{{ __('site.ls_records_note') }}</p>
  @foreach ($l['events'] as $e)
    <p><strong>{{ __('site.ls_k_'.$e['kind']) }}</strong> · {{ $e['side'] === 'owner' ? __('site.you') : ($e['side'] === 'system' ? __('site.ls_system') : $l['other_party']) }} · {{ $t($e['created_at']) }}
      @if ($e['event_date']) · {{ $e['event_date'] }}@endif @if ($e['amount']) · LKR {{ \App\Support\Money::format($e['amount']) }}@endif<br><span class="prewrap">{{ $e['body'] }}</span></p>
  @endforeach
  @if (in_array($l['status'], ['confirmed', 'active', 'disputed'], true))
  <form method="post" action="{{ route('site.biz.pr.lease.record', $l['id']) }}">@csrf
    <div class="bz-3">
      <div><label for="kind">{{ __('site.ls_record_kind') }}</label><select id="kind" name="kind">@foreach (\App\Domain\Property\Services\LeaseService::EVENT_KINDS as $k)<option value="{{ $k }}">{{ __('site.ls_k_'.$k) }}</option>@endforeach</select></div>
      <div><label for="amount">{{ __('site.ls_amount') }}</label><input id="amount" name="amount" inputmode="decimal"></div>
      <div><label for="event_date">{{ __('site.lw_date') }}</label><input id="event_date" type="date" name="event_date"></div>
    </div>
    <label for="rbody">{{ __('site.ls_record_text') }}</label><textarea id="rbody" name="body" rows="3" required minlength="2" maxlength="2000"></textarea>
    <p class="muted">{{ __('site.ls_payment_note') }}</p>
    <button class="btn secondary" type="submit">{{ __('site.save') }}</button>
  </form>
  @endif
</div>
@endsection
