@extends('layouts.admin')
@section('title', __('admin.nav.ads'))
@section('main_class', 'wide')
@section('content')
@php($M = \App\Support\Money::class)
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
<h1>{{ __('admin.nav.ads') }}</h1>
<p class="muted">{{ __('admin.ads.intro') }}</p>
<p>
  @foreach (\App\Http\Controllers\Admin\AdController::FILTERS as $st)
    <a href="{{ route('admin.ads.index', ['status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.ads.status_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($campaigns->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.ads.advertiser') }}</th><th>{{ __('admin.ads.placement') }}</th><th>{{ __('admin.ads.dates') }}</th><th>{{ __('admin.ads.price') }}</th><th>{{ __('admin.finance.status') }}</th></tr></thead>
  <tbody>
  @foreach ($campaigns as $c)
    <tr>
      <td><a href="{{ route('admin.ads.show', $c->id) }}"><code>{{ $c->number }}</code></a></td>
      <td>{{ $c->actor?->organization?->displayName() ?? $c->actor?->user?->profile?->display_name ?? '—' }}</td>
      <td>{{ $c->placement?->label() }}</td>
      <td>{{ $c->start_on->format('Y-m-d') }} – {{ $c->end_on->format('Y-m-d') }}</td>
      <td>{{ $c->price !== null ? $M::format($c->price) : '—' }}@if ($c->free) <span class="pill">{{ __('admin.ads.free') }}</span>@endif</td>
      <td>{{ __('admin.ads.display_'.$c->displayStatus()) }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $campaigns])
@endif

<div class="card">
  <h2>{{ __('admin.ads.placements_title') }}</h2>
  <p class="muted">{{ __('admin.ads.placements_intro') }}</p>
  @foreach ($placements as $p)
    <details @if ($errors->any() && old('placement_id') === $p->id) open @endif>
      <summary><strong>{{ $p->label() }}</strong> <code>{{ $p->code }}</code> · {{ __('admin.ads.surface_'.$p->surface) }} · {{ $p->image_width }}×{{ $p->image_height }} ·
        {{ $p->price_per_day !== null ? $M::format($p->price_per_day).' / '.__('admin.ads.day') : __('admin.ads.not_for_sale') }} · {{ $p->active ? __('admin.billing.on') : __('admin.billing.off') }}</summary>
      @if ($me->hasPermission($P::FinanceApprove))
        <form method="post" action="{{ route('admin.ads.placement', $p->id) }}">@csrf
          <input type="hidden" name="placement_id" value="{{ $p->id }}">
          @include('admin.ads.placement_fields', ['p' => $p, 'id' => $p->id])
          <button type="submit">{{ __('admin.ads.save') }}</button>
        </form>
      @endif
    </details>
  @endforeach
  @if ($me->hasPermission($P::FinanceApprove))
    <details @if ($errors->any() && old('placement_id') === 'new') open @endif>
      <summary>{{ __('admin.ads.add_placement') }}</summary>
      <form method="post" action="{{ route('admin.ads.placement.create') }}">@csrf
        <input type="hidden" name="placement_id" value="new">
        <label for="code-new">{{ __('admin.ads.code') }}</label><input id="code-new" name="code" value="{{ old('code') }}" pattern="[a-z][a-z0-9_]*" maxlength="40" required>
        <p class="muted">{{ __('admin.ads.code_help') }}</p>
        @include('admin.ads.placement_fields', ['p' => null, 'id' => 'new'])
        <button type="submit">{{ __('admin.ads.add_placement') }}</button>
      </form>
    </details>
  @endif
  @if ($errors->any())@foreach ($errors->all() as $e)<p class="error">{{ $e }}</p>@endforeach @endif
</div>

<div class="card">
  <h2>{{ __('admin.ads.rules_title') }}</h2>
  <ul>
    <li>{{ __('admin.ads.rule_days', ['min' => $rules['min_days'], 'max' => $rules['max_days']]) }}</li>
    <li>{{ __('admin.ads.rule_open', ['n' => $rules['max_open_campaigns']]) }}</li>
    <li>{{ $rules['discount_from_days'] > 0 && $rules['discount_percent'] > 0 ? __('admin.ads.rule_discount', ['days' => $rules['discount_from_days'], 'pct' => $rules['discount_percent']]) : __('admin.ads.rule_no_discount') }}</li>
  </ul>
  <p class="muted">{{ __('admin.ads.rules_how') }}</p>
  @if ($me->hasPermission($P::ConfigView))<p><a href="{{ route('admin.settings.index') }}">{{ __('admin.billing.open_settings') }}</a></p>@endif
</div>
@endsection
