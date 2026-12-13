@extends('site.layout')
@section('title', $b['number'])
@section('noindex', '1')
@section('content')
@php($M = \App\Support\Money::class)
<p><a href="{{ route('site.rentals.mine') }}">← {{ __('site.my_rentals') }}</a></p>
<div class="card">
  <h1>{{ $b['item']['title'] }}</h1>
  <p class="muted">{{ $b['number'] }} · {{ $b['provider_name'] }} · <strong>{{ __('site.bstatus_'.$b['status']) }}</strong></p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <ul>
    <li>{{ __('site.dates') }}: {{ $b['start_date'] }} → {{ $b['end_date'] }} · ×{{ $b['quantity'] }}@if ($b['units'] !== []) ({{ implode(', ', $b['units']) }})@endif</li>
    <li>{{ __('site.rental_price') }}: LKR {{ $M::format($b['rental_amount']) }}</li>
    @if ($b['deposit_amount'])<li>{{ __('site.deposit') }}: LKR {{ $M::format($b['deposit_amount']) }}@if ($b['deposit_received']) · {{ __('site.deposit_received') }} LKR {{ $M::format($b['deposit_received']) }}@endif @if ($b['deposit_returned'] !== null) · {{ __('site.deposit_returned') }} LKR {{ $M::format($b['deposit_returned']) }}@endif</li>@endif
    <li>{{ __('site.site_district') }}: {{ $b['site_district']['name'] }}@if ($b['site_area']) · {{ $b['site_area'] }}@endif</li>
    @if ($b['decline_reason'])<li>{{ __('site.reason') }}: {{ $b['decline_reason'] }}</li>@endif
  </ul>
  <p class="muted">{{ __('site.pay_provider_directly') }}</p>

  @if ($b['status'] === 'proposed')
    <p class="notice">{{ __('site.proposed_dates', ['start' => $b['proposed_start'], 'end' => $b['proposed_end']]) }}</p>
    <form method="post" action="{{ route('site.rentals.act', [$b['id'], 'accept-proposal']) }}">@csrf <button class="btn" type="submit">{{ __('site.accept_new_dates') }}</button></form>
  @endif
  @if ($b['status'] === 'active' && $b['extension_end'] === null)
    <form method="post" action="{{ route('site.rentals.act', [$b['id'], 'extension']) }}">@csrf
      <label for="end_date">{{ __('site.keep_until') }}</label><input id="end_date" name="end_date" type="date" required>
      <button class="btn secondary" type="submit">{{ __('site.ask_extension') }}</button>
    </form>
  @elseif ($b['extension_end'])
    <p class="notice">{{ __('site.extension_asked', ['date' => $b['extension_end']]) }}</p>
  @endif
  @if (in_array($b['status'], ['requested', 'proposed', 'confirmed'], true))
    <form method="post" action="{{ route('site.rentals.act', [$b['id'], 'cancel']) }}">@csrf
      <label for="reason">{{ __('site.reason_optional') }}</label><input id="reason" name="reason" maxlength="300">
      <button class="link" type="submit">{{ __('site.cancel_booking') }}</button>
    </form>
  @endif
</div>

@foreach ($b['records'] as $r)
  <div class="card">
    <h2>{{ $r['kind'] === 'handover' ? __('site.handover') : __('site.returned') }}</h2>
    <p class="prewrap">{{ $r['condition_note'] }}</p>
    <p class="muted">@if ($r['accessories']){{ __('site.accessories') }}: {{ $r['accessories'] }} · @endif @if ($r['meter_reading']){{ __('site.meter') }}: {{ $r['meter_reading'] }} · @endif @if ($r['fuel_level']){{ __('site.fuel') }}: {{ $r['fuel_level'] }}@endif</p>
    @if ($r['kind'] === 'handover' && $r['customer_ack_at'] === null && $b['status'] === 'active')
      <form method="post" action="{{ route('site.rentals.act', [$b['id'], 'acknowledge']) }}">@csrf
        <label for="note">{{ __('site.note_optional') }}</label><input id="note" name="note" maxlength="500">
        <button class="btn" type="submit">{{ __('site.confirm_received') }}</button>
      </form>
    @elseif ($r['customer_ack_at'])
      <p class="muted">{{ __('site.you_confirmed') }}@if ($r['customer_note']) — {{ $r['customer_note'] }}@endif</p>
    @endif
  </div>
@endforeach

@if ($b['charges'] !== [])
  <div class="card">
    <h2>{{ __('site.extra_charges') }}</h2>
    @foreach ($b['charges'] as $c)
      <div class="charge">
        <p><strong>{{ __('site.charge_'.$c['kind']) }}</strong> — LKR {{ $M::format($c['amount']) }} · {{ __('site.cstatus_'.$c['status']) }}<br><span class="prewrap">{{ $c['description'] }}</span>
          @if ($c['customer_note'])<br><span class="muted">{{ __('site.you') }}: {{ $c['customer_note'] }}</span>@endif</p>
        @if ($c['status'] === 'proposed')
          <form method="post" action="{{ route('site.rentals.charge', [$c['id'], 'accept']) }}" class="inline">@csrf <button class="btn secondary" type="submit">{{ __('site.accept_charge') }}</button></form>
          <form method="post" action="{{ route('site.rentals.charge', [$c['id'], 'dispute']) }}">@csrf
            <label for="n-{{ $c['id'] }}">{{ __('site.dispute_reason') }}</label><input id="n-{{ $c['id'] }}" name="note" maxlength="500" required>
            <button class="link" type="submit">{{ __('site.dispute_charge') }}</button>
          </form>
        @endif
      </div>
    @endforeach
  </div>
@endif

<div class="card">
  <h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $b['provider_name'] }}</strong>
      · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  <form method="post" action="{{ route('site.rentals.act', [$b['id'], 'message']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label>
    <textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'rental_booking', 'id' => $b['id']])
@endsection
