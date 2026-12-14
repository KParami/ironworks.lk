@extends('site.layout')
@section('title', $i['number'])
@section('noindex', '1')
@section('content')
@include('site.business.pr._nav')
@php($t = fn ($v) => \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Colombo')->format('Y-m-d H:i'))
@php($open = in_array($i['status'], ['open', 'answered', 'details_requested'], true))
<div class="card">
  <p class="muted">{{ $i['number'] }} · {{ $i['listing']['number'] }}</p>
  <h1>{{ $i['listing']['title'] }} <span class="pill">{{ __('site.prw_iq_'.$i['status']) }}</span></h1>
  <p><strong>{{ $i['seeker'] }}</strong> · {{ __('site.pr_purpose') }}: {{ __('site.pr_'.$i['purpose']) }}@if ($i['area_needed']) · {{ __('site.pr_area_needed') }}: {{ $i['area_needed'] }}@endif
    @if ($i['move_in']) · {{ __('site.pr_move_in') }}: {{ $i['move_in'] }}@endif @if ($i['duration_months']) · {{ $i['duration_months'] }} {{ __('site.pr_months') }}@endif
    @if ($i['budget']) · {{ __('site.pr_budget') }}: LKR {{ \App\Support\Money::format($i['budget']) }}@endif</p>
  @if ($i['intended_use'])<p>{{ __('site.pr_intended_use') }}: {{ $i['intended_use'] }}</p>@endif
  @if ($i['message'])<p class="prewrap">{{ $i['message'] }}</p>@endif
  <p class="muted">{{ $i['address_shared'] ? __('site.prw_address_shared') : __('site.prw_address_not_shared') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if ($open)
    <form method="post" action="{{ route('site.biz.pr.inquiry.act', [$i['id'], 'answer']) }}" id="answer">@csrf
      <label for="text">{{ __('site.prw_reply') }}</label><textarea id="text" name="text" rows="3" maxlength="2000"></textarea>
      <div class="bz-actions">
        <button class="btn" type="submit">{{ __('site.prw_answer') }}</button>
        <button class="btn secondary" type="submit" formaction="{{ route('site.biz.pr.inquiry.act', [$i['id'], 'request_details']) }}">{{ __('site.prw_ask_details') }}</button>
        <button class="btn secondary" type="submit" formaction="{{ route('site.biz.pr.inquiry.act', [$i['id'], 'decline']) }}">{{ __('site.hw_decline') }}</button>
      </div>
    </form>
    @if (! $i['address_shared'])
      <form method="post" action="{{ route('site.biz.pr.inquiry.act', [$i['id'], 'share_address']) }}">@csrf <button class="link" type="submit">{{ __('site.prw_share_address') }}</button></form>
    @endif
  @endif
</div>

<div class="card" id="viewings"><h2>{{ __('site.pr_viewings') }}</h2>
  @foreach ($i['viewings'] as $v)
    <div class="bz-issue"><p>{{ $v['local'] }} · <span class="pill">{{ __('site.pr_vw_'.$v['status']) }}</span> · {{ $v['proposed_by'] === 'owner' ? __('site.you') : $i['seeker'] }}
      @if ($v['cancel_reason'])<br><span class="muted">{{ $v['cancel_reason'] }}</span>@endif</p>
      <div class="bz-actions">
        @if ($v['status'] === 'proposed' && $v['proposed_by'] === 'seeker')
          <form method="post" action="{{ route('site.biz.pr.viewing.act', [$v['id'], 'confirm']) }}">@csrf <button class="btn" type="submit">{{ __('site.pr_confirm') }}</button></form>
          <form method="post" action="{{ route('site.biz.pr.viewing.act', [$v['id'], 'alternative']) }}">@csrf <input type="datetime-local" name="starts_at" required aria-label="{{ __('site.pr_viewing_time') }}"><button class="btn secondary" type="submit">{{ __('site.prw_other_time') }}</button></form>
          <form method="post" action="{{ route('site.biz.pr.viewing.act', [$v['id'], 'decline']) }}">@csrf <input name="reason" maxlength="300" placeholder="{{ __('site.hw_decline_reason') }}" aria-label="{{ __('site.hw_decline_reason') }}"><button class="link" type="submit">{{ __('site.hw_decline') }}</button></form>
        @endif
        @if (in_array($v['status'], ['proposed', 'confirmed'], true))
          <form method="post" action="{{ route('site.biz.pr.viewing.act', [$v['id'], 'cancel']) }}">@csrf <input name="reason" maxlength="300" placeholder="{{ __('site.hw_reason') }}" aria-label="{{ __('site.hw_reason') }}"><button class="link" type="submit">{{ __('site.pr_cancel_viewing') }}</button></form>
        @endif
        @if ($v['status'] === 'confirmed')
          <form method="post" action="{{ route('site.biz.pr.viewing.act', [$v['id'], 'completed']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.prw_viewing_done') }}</button></form>
          <form method="post" action="{{ route('site.biz.pr.viewing.act', [$v['id'], 'no_show']) }}">@csrf <button class="link" type="submit">{{ __('site.prw_no_show') }}</button></form>
        @endif
      </div>
    </div>
  @endforeach
  @if ($open)
    <form method="post" action="{{ route('site.biz.pr.viewing.propose', $i['id']) }}" class="bz-3">@csrf
      <div><label for="vs">{{ __('site.pr_viewing_time') }}</label><input id="vs" type="datetime-local" name="starts_at" required></div>
      <div><label for="vm">{{ __('site.pr_viewing_length') }}</label><input id="vm" type="number" name="minutes" min="15" max="240" value="60"></div>
      <div><button class="btn secondary" type="submit">{{ __('site.pr_propose') }}</button></div>
    </form>
  @endif
</div>

@if ($leaseOn || $offers !== [])
<div class="card" id="lease-offers"><h2>{{ __('site.prw_lease_offers') }}</h2>
  <p class="muted">{{ __('site.ls_not_agreement') }}</p>
  @foreach (array_reverse($offers) as $o)
    <div class="bz-issue"><p><strong>{{ __('site.ls_version', ['v' => $o['version']]) }}</strong> · <span class="pill">{{ __('site.ls_ostatus_'.$o['status']) }}</span>
      @if ($o['status'] === 'sent')<form method="post" action="{{ route('site.biz.pr.offer.withdraw', $o['id']) }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.bz_withdraw') }}</button></form>@endif</p>
      @include('site.property._offer_terms', ['o' => $o])</div>
  @endforeach
  @if ($leaseId)<p><a href="{{ route('site.biz.pr.lease', $leaseId) }}" id="go-lease">{{ __('site.prw_open_lease') }}</a></p>@endif
  @if ($leaseOn && $open && ! $leaseId)
  @php($last = $offers === [] ? null : end($offers))
  <h3>{{ $offers === [] ? __('site.prw_send_offer') : __('site.prw_new_version') }}</h3>
  <form method="post" action="{{ route('site.biz.pr.offer', $i['id']) }}">@csrf
    <div class="bz-3">
      <div><label for="unit">{{ __('site.ls_unit') }}</label><input id="unit" name="unit" required minlength="2" maxlength="120" value="{{ old('unit', $last['unit'] ?? $i['listing']['title']) }}"></div>
      <div><label for="start_date">{{ __('site.prw_from') }}</label><input id="start_date" type="date" name="start_date" required value="{{ old('start_date', $last['start_date'] ?? $i['move_in']) }}"></div>
      <div><label for="end_date">{{ __('site.prw_to') }}</label><input id="end_date" type="date" name="end_date" required value="{{ old('end_date', $last['end_date'] ?? '') }}"></div>
      <div><label for="rent">{{ __('site.pr_rent') }} (LKR)</label><input id="rent" name="rent" inputmode="decimal" required value="{{ old('rent', $last['rent'] ?? '') }}"></div>
      <div><label for="rent_period">{{ __('site.prw_period') }}</label><select id="rent_period" name="rent_period">@foreach (['month', 'year', 'day'] as $p)<option value="{{ $p }}" @selected(old('rent_period', $last['rent_period'] ?? 'month') === $p)>{{ __('site.pr_per_'.$p) }}</option>@endforeach</select></div>
      <div><label for="deposit">{{ __('site.pr_deposit') }} (LKR)</label><input id="deposit" name="deposit" inputmode="decimal" value="{{ old('deposit', $last['deposit'] ?? '') }}"></div>
      <div><label for="advance">{{ __('site.pr_advance') }} (LKR)</label><input id="advance" name="advance" inputmode="decimal" value="{{ old('advance', $last['advance'] ?? '') }}"></div>
      <div><label for="notice_days">{{ __('site.pr_notice') }}</label><input id="notice_days" type="number" name="notice_days" min="1" max="730" value="{{ old('notice_days', $last['notice_days'] ?? '') }}"></div>
      <div><label for="valid_until">{{ __('site.ls_valid_until') }}</label><input id="valid_until" type="date" name="valid_until" required value="{{ old('valid_until', '') }}"></div>
    </div>
    <label for="payment_schedule">{{ __('site.ls_schedule') }}</label><input id="payment_schedule" name="payment_schedule" required minlength="3" maxlength="300" value="{{ old('payment_schedule', $last['payment_schedule'] ?? '') }}">
    @foreach (['fees', 'inclusions', 'restrictions', 'maintenance', 'renewal'] as $f)
      <label for="{{ $f }}">{{ __('site.ls_'.$f) }}</label><input id="{{ $f }}" name="{{ $f }}" maxlength="500" value="{{ old($f, $last[$f] ?? '') }}">
    @endforeach
    <label for="conditions">{{ __('site.ls_conditions') }}</label><textarea id="conditions" name="conditions" rows="3" maxlength="2000">{{ old('conditions', $last['conditions'] ?? '') }}</textarea>
    <button class="btn" type="submit">{{ $offers === [] ? __('site.prw_send_offer') : __('site.prw_new_version') }}</button>
  </form>
  @endif
</div>
@endif

<div class="card" id="inquiry-messages"><h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.prw_messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $i['seeker'] }}</strong> · {{ $t($m['created_at']) }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  <form method="post" action="{{ route('site.biz.pr.inquiry.message', $i['id']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'property_inquiry', 'id' => $i['id'], 'biz' => true])
@endsection
