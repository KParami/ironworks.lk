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
  <table>
    <thead><tr><th>{{ __('admin.ads.placement') }}</th><th>{{ __('admin.ads.surface') }}</th><th>{{ __('admin.ads.size') }}</th><th>{{ __('admin.ads.slots') }}</th><th>{{ __('admin.ads.price_per_day') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($placements as $p)
      <tr>
        <td>{{ $p->label() }}</td><td>{{ __('admin.ads.surface_'.$p->surface) }}</td><td>{{ $p->image_width }}×{{ $p->image_height }}</td>
        @if ($me->hasPermission($P::FinanceApprove))
          <td colspan="3">
            <form method="post" action="{{ route('admin.ads.placement', $p->id) }}">@csrf
              <label for="slots-{{ $p->id }}">{{ __('admin.ads.slots') }}</label><input id="slots-{{ $p->id }}" name="slots" type="number" min="1" max="20" value="{{ $p->slots }}" required>
              <label for="price-{{ $p->id }}">{{ __('admin.ads.price_per_day') }}</label><input id="price-{{ $p->id }}" name="price_per_day" inputmode="decimal" value="{{ $p->price_per_day }}" placeholder="{{ __('admin.ads.not_for_sale') }}">
              <label for="active-{{ $p->id }}">{{ __('admin.ads.active') }}</label>
              <select id="active-{{ $p->id }}" name="active"><option value="1" @selected($p->active)>{{ __('admin.billing.on') }}</option><option value="0" @selected(! $p->active)>{{ __('admin.billing.off') }}</option></select>
              <button type="submit">{{ __('admin.ads.save') }}</button>
            </form>
          </td>
        @else
          <td>{{ $p->slots }}</td><td>{{ $p->price_per_day !== null ? $M::format($p->price_per_day) : __('admin.ads.not_for_sale') }}</td><td>{{ $p->active ? __('admin.billing.on') : __('admin.billing.off') }}</td>
        @endif
      </tr>
    @endforeach
    </tbody>
  </table>
  @foreach (['price_per_day', 'slots', 'active'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
</div>
@endsection
