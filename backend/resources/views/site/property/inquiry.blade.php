@extends('site.layout')
@section('title', $i['number'])
@section('noindex', '1')
@section('content')
@php($open = in_array($i['status'], ['open', 'answered', 'details_requested'], true))
@php($active = collect($i['viewings'])->contains(fn ($v) => in_array($v['status'], ['proposed', 'confirmed'], true)))
<p><a href="{{ route('site.property.mine') }}">← {{ __('site.pr_my') }}</a></p>
<div class="card">
  <h1>{{ $i['listing']['title'] }}</h1>
  <p class="muted">{{ $i['number'] }} · {{ $i['listing']['town'] }} · {{ $i['listing']['owner'] }} · <strong>{{ __('site.pr_iq_'.$i['status']) }}</strong></p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if ($side === 'owner')
    <p>{{ __('site.pr_owner_use_app') }}</p>
  @else
    <p id="address"><strong>{{ __('site.pr_address') }}:</strong> {{ $i['exact_address'] ?? __('site.pr_address_hidden') }}</p>
  @endif
  <ul>
    <li>{{ __('site.pr_purpose') }}: {{ $i['purpose'] === 'rent' ? __('site.pr_rent') : __('site.pr_lease') }}</li>
    <li>{{ __('site.pr_intended_use') }}: {{ $i['intended_use'] }}</li>
    @if ($i['duration_months'])<li>{{ __('site.pr_months') }}: {{ $i['duration_months'] }}</li>@endif
  </ul>
  @if ($i['decline_reason'])<p class="error">{{ __('site.pr_declined', ['reason' => $i['decline_reason']]) }}</p>@endif
  @if ($side === 'seeker' && $open)
    <form method="post" action="{{ route('site.property.act', [$i['id'], 'close']) }}">@csrf <button class="link" type="submit">{{ __('site.pr_close') }}</button></form>
  @endif
</div>
@if ($side === 'seeker')
<div class="card" id="viewings">
  <h2>{{ __('site.pr_viewings') }}</h2>
  <p class="muted">{{ __('site.pr_viewing_note') }}</p>
  @foreach ($i['viewings'] as $v)
    <div class="day">
      <p><strong>{{ $v['local'] }}</strong> · {{ __('site.pr_vw_'.$v['status']) }}@if ($v['cancel_reason']) · {{ $v['cancel_reason'] }}@endif</p>
      @if ($v['status'] === 'proposed' && $v['proposed_by'] === 'owner')
        <form method="post" action="{{ route('site.property.viewing', [$v['id'], 'confirm']) }}" class="inline">@csrf <button class="btn" type="submit">{{ __('site.pr_confirm') }}</button></form>
        <form method="post" action="{{ route('site.property.viewing', [$v['id'], 'decline']) }}" class="inline">@csrf <button class="btn secondary" type="submit">{{ __('site.pr_decline') }}</button></form>
      @elseif ($v['status'] === 'proposed')
        <p class="muted">{{ __('site.pr_waiting_owner') }}</p>
      @endif
      @if (in_array($v['status'], ['proposed', 'confirmed'], true))
        <form method="post" action="{{ route('site.property.viewing', [$v['id'], 'cancel']) }}" class="inline">@csrf
          <label for="r-{{ $v['id'] }}">{{ __('site.reason') }}</label><input id="r-{{ $v['id'] }}" name="reason" maxlength="300" required>
          <button class="link" type="submit">{{ __('site.pr_cancel_viewing') }}</button>
        </form>
      @endif
    </div>
  @endforeach
  @if ($open && ! $active)
    <form method="post" action="{{ route('site.property.act', [$i['id'], 'viewing']) }}">@csrf
      <label for="starts_at">{{ __('site.pr_viewing_time') }}</label><input id="starts_at" name="starts_at" type="datetime-local" min="{{ $minTime }}" required>
      <label for="minutes">{{ __('site.pr_viewing_length') }}</label>
      <select id="minutes" name="minutes">@foreach ([30, 60, 90, 120] as $m)<option value="{{ $m }}" @selected($m === 60)>{{ $m }}</option>@endforeach</select>
      <button class="btn" type="submit">{{ __('site.pr_propose') }}</button>
    </form>
  @endif
</div>
@if ($leaseOn)
<div class="card" id="lease">
  <h2>{{ __('site.ls_offer') }}</h2>
  <p class="muted">{{ __('site.ls_not_agreement') }}</p>
  @if ($offers === [])
    <p>{{ __('site.ls_no_offer') }}</p>
  @else
    @php($o = $offers[0])
    <h3>{{ __('site.ls_version', ['v' => $o['version']]) }} · {{ __('site.ls_ostatus_'.$o['status']) }}</h3>
    @include('site.property._offer_terms', ['o' => $o])
    @if ($o['status'] === 'sent')
      @if ($terms === null)
        <p class="error">{{ __('errors.lease.terms_missing') }}</p>
      @else
        <details open><summary>{{ $terms['title'] }} ({{ __('site.ls_terms_version', ['v' => $terms['version']]) }})</summary><div class="prewrap">{{ $terms['body'] }}</div></details>
        <form method="post" action="{{ route('site.property.offer', [$o['id'], 'accept']) }}">@csrf
          <input type="hidden" name="version" value="{{ $o['version'] }}"><input type="hidden" name="terms_version" value="{{ $terms['version'] }}">
          <label><input type="checkbox" name="acknowledge" value="1" required> {{ __('site.ls_acknowledge', ['v' => $o['version']]) }}</label>
          <button class="btn" type="submit">{{ __('site.ls_accept') }}</button>
        </form>
      @endif
      <form method="post" action="{{ route('site.property.offer', [$o['id'], 'decline']) }}">@csrf <button class="link" type="submit">{{ __('site.pr_decline') }}</button></form>
    @endif
    @if (count($offers) > 1)
      <details><summary>{{ __('site.ls_earlier', ['n' => count($offers) - 1]) }}</summary>
        @foreach (array_slice($offers, 1) as $old)<h4>{{ __('site.ls_version', ['v' => $old['version']]) }} · {{ __('site.ls_ostatus_'.$old['status']) }}</h4>@include('site.property._offer_terms', ['o' => $old])@endforeach
      </details>
    @endif
  @endif
</div>
@endif
<div class="card" id="messages">
  <h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $i['listing']['owner'] }}</strong>
      · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  @if ($open)
    <form method="post" action="{{ route('site.property.act', [$i['id'], 'message']) }}">@csrf
      <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
      <button class="btn" type="submit">{{ __('site.send') }}</button>
    </form>
  @endif
</div>
@endif
@include('site.safety._conversation', ['kind' => 'property_inquiry', 'id' => $i['id']])
@endsection
