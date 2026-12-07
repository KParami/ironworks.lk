@extends('layouts.admin')
@section('title', $c->number)
@section('content')
@php($M = \App\Support\Money::class)
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
<p><a href="{{ route('admin.ads.index', ['status' => $c->status]) }}">← {{ __('admin.nav.ads') }}</a></p>
<h1><code>{{ $c->number }}</code> · {{ __('admin.ads.display_'.$c->displayStatus()) }}</h1>
<dl>
  <dt>{{ __('admin.ads.advertiser') }}</dt><dd>{{ $c->actor?->organization?->displayName() ?? $c->actor?->user?->profile?->display_name ?? '—' }}</dd>
  <dt>{{ __('admin.ads.title') }}</dt><dd>{{ $c->title }}</dd>
  <dt>{{ __('admin.ads.placement') }}</dt><dd>{{ $c->placement?->label() }}</dd>
  <dt>{{ __('admin.ads.dates') }}</dt><dd>{{ $c->start_on->format('Y-m-d') }} – {{ $c->end_on->format('Y-m-d') }}</dd>
  <dt>{{ __('admin.ads.districts') }}</dt><dd>{{ $c->districts === [] ? __('admin.ads.all_country') : implode(', ', array_map(fn ($d) => \App\Domain\Geo\Support\SriLankaGeo::DISTRICTS[$d][app()->getLocale()] ?? $d, $c->districts)) }}</dd>
  <dt>{{ __('admin.ads.price') }}</dt><dd>{{ $c->price !== null ? $M::format($c->price) : '—' }}@if ($c->free) <span class="pill">{{ __('admin.ads.free') }}</span>@endif</dd>
  <dt>{{ __('admin.ads.link') }}</dt><dd>@if ($c->link_url)<code>{{ $c->link_url }}</code>@else — @endif</dd>
  @if ($c->invoice)<dt>{{ __('admin.billing.number') }}</dt><dd>@if ($me->hasPermission($P::FinancePrepare) || $me->hasPermission($P::FinanceApprove))<a href="{{ route('admin.billing.show', $c->invoice->id) }}">{{ $c->invoice->number }}</a>@else{{ $c->invoice->number }}@endif · {{ __('admin.billing.status_'.$c->invoice->status) }}</dd>@endif
  <dt>{{ __('admin.ads.stats') }}</dt><dd>{{ __('admin.ads.stats_line', ['i' => $stats['impressions'], 'c' => $stats['clicks']]) }}</dd>
  @if ($c->message_to_advertiser)<dt>{{ __('admin.ads.message') }}</dt><dd class="prewrap">{{ $c->message_to_advertiser }}</dd>@endif
  @if ($c->staff_note)<dt>{{ __('admin.billing.staff_note') }}</dt><dd class="prewrap">{{ $c->staff_note }}</dd>@endif
</dl>

<div class="card">
  <h2>{{ __('admin.ads.content') }}</h2>
  <p class="muted">{{ __('admin.ads.sponsored_note') }}</p>
  @foreach (['en', 'si', 'ta'] as $loc)
    <p><strong>{{ strtoupper($loc) }}</strong> · {{ $c->headline[$loc] ?? '' }}@if (! empty($c->body[$loc]))<br><span class="prewrap">{{ $c->body[$loc] }}</span>@endif</p>
  @endforeach
  @if ($c->creative_key || ($file && $file->state === \App\Domain\Files\Models\StoredFile::CLEAN))
    <img src="{{ route('admin.ads.creative', $c->id) }}" alt="{{ __('admin.ads.image') }}" style="max-width:100%;height:auto;border:1px solid var(--line)">
  @elseif ($file)
    <p class="pill">{{ __('admin.ads.image_not_scanned') }}</p>
  @else
    <p class="muted">{{ __('admin.ads.no_image') }}</p>
  @endif
</div>

@if ($c->status === 'submitted' && $me->hasPermission($P::ContentPublish))
<div class="card">
  <h2>{{ __('admin.ads.review') }}</h2>
  <p class="muted">{{ __('admin.ads.review_help') }}</p>
  <form method="post" action="{{ route('admin.ads.decide', $c->id) }}">@csrf
    <label for="note">{{ __('admin.billing.staff_note') }}</label><input id="note" name="note" maxlength="500">
    <label for="message">{{ __('admin.ads.message_to_advertiser') }}</label><textarea id="message" name="message" maxlength="500" rows="3">{{ old('message') }}</textarea>
    @foreach (['message', 'note', 'decision'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
    <button class="primary" type="submit" name="decision" value="approve">{{ __('admin.ads.approve_invoice') }}</button>
    <button type="submit" name="decision" value="approve_free">{{ __('admin.ads.approve_free') }}</button>
    <button type="submit" name="decision" value="reject">{{ __('admin.ads.reject') }}</button>
  </form>
</div>
@endif

@if ($c->status === 'awaiting_payment' && $c->free)
<div class="card">
  <h2>{{ __('admin.ads.free_title') }}</h2>
  @if ($me->hasPermission($P::FinanceApprove) && $c->reviewed_by_staff_id !== $me->id)
    <form method="post" action="{{ route('admin.ads.approve-free', $c->id) }}">@csrf
      <button class="primary" type="submit">{{ __('admin.ads.approve_free_confirm') }}</button>
    </form>
  @else
    <p class="muted">{{ __('admin.billing.waiting_other_person') }}</p>
  @endif
</div>
@endif

@if ($c->status === 'paid' && ($me->hasPermission($P::ContentPublish) || $me->hasPermission($P::ModerationAct)))
<div class="card">
  <h2>{{ __('admin.ads.stop_title') }}</h2>
  <form method="post" action="{{ route('admin.ads.pause', $c->id) }}">@csrf
    @if ($c->paused)
      <input type="hidden" name="paused" value="0"><button type="submit">{{ __('admin.ads.resume') }}</button>
    @else
      <input type="hidden" name="paused" value="1">
      <label for="reason">{{ __('admin.ads.stop_reason') }}</label><input id="reason" name="reason" maxlength="300" required>
      <button class="primary" type="submit">{{ __('admin.ads.stop') }}</button>
    @endif
    @error('reason')<p class="error">{{ $message }}</p>@enderror
  </form>
</div>
@endif
@endsection
