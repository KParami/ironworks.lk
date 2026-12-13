@extends('site.layout')
@section('title', $l['number'])
@section('noindex', '1')
@section('content')
@php($M = \App\Support\Money::class)
<p><a href="{{ route('site.property.leases') }}">← {{ __('site.ls_my') }}</a></p>
<div class="card">
  <h1>{{ $l['listing']['title'] }}</h1>
  <p class="muted">{{ $l['number'] }} · <strong>{{ __('site.ls_status_'.$l['status']) }}</strong> · {{ $l['other_party'] }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if ($l['exact_address'])<p><strong>{{ __('site.pr_address') }}:</strong> {{ $l['exact_address'] }}</p>@endif
  <p class="muted">{{ __('site.ls_terms_ack', ['v' => $l['terms_version']]) }}</p>
  @if ($l['closed_reason'])<p class="error">{{ $l['closed_reason'] }}</p>@endif
  @include('site.property._offer_terms', ['o' => $l['offer']])
  <p class="muted">{{ __('site.ls_not_agreement') }}</p>
  @if ($side === 'owner' && $l['status'] === 'accepted')<p>{{ __('site.ls_owner_app') }}</p>@endif
  @if (in_array($l['status'], ['accepted', 'confirmed'], true) && $l['start_date'] > $today)
    <form method="post" action="{{ route('site.property.lease-act', [$l['id'], 'cancel']) }}">@csrf
      <label for="reason">{{ __('site.reason') }}</label><input id="reason" name="reason" maxlength="300" required>
      <button class="link" type="submit">{{ __('site.ls_cancel') }}</button>
    </form>
  @endif
</div>
<div class="card" id="records">
  <h2>{{ __('site.ls_records') }}</h2>
  <p class="muted">{{ __('site.ls_records_note') }}</p>
  @foreach ($l['events'] as $e)
    <p><strong>{{ __('site.ls_k_'.$e['kind']) }}</strong> · {{ $e['side'] === 'system' ? __('site.ls_system') : ($e['side'] === $side ? __('site.you') : $l['other_party']) }}
      · {{ \Illuminate\Support\Carbon::parse($e['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}
      <br><span class="prewrap">{{ $e['body'] }}</span>@if ($e['amount']) · LKR {{ $M::format($e['amount']) }}@endif</p>
  @endforeach
  @if (in_array($l['status'], ['confirmed', 'active', 'disputed'], true) || $l['status'] === 'accepted')
    <form method="post" action="{{ route('site.property.lease-act', [$l['id'], 'record']) }}">@csrf
      <label for="kind">{{ __('site.ls_record_kind') }}</label>
      <select id="kind" name="kind">
        @foreach ($l['status'] === 'accepted' ? ['note'] : array_values(array_diff(\App\Domain\Property\Services\LeaseService::EVENT_KINDS, $side === 'owner' && $l['status'] === 'active' ? [] : ['return'])) as $k)
          <option value="{{ $k }}">{{ __('site.ls_k_'.$k) }}</option>
        @endforeach
      </select>
      <label for="body">{{ __('site.ls_record_text') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
      <label for="amount">{{ __('site.ls_amount') }}</label><input id="amount" name="amount" inputmode="decimal" pattern="\d{1,11}(\.\d{1,2})?">
      <p class="muted">{{ __('site.ls_payment_note') }}</p>
      <button class="btn" type="submit">{{ __('site.save') }}</button>
    </form>
  @endif
</div>
@endsection
