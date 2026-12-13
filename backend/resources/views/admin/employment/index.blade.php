@extends('layouts.admin')
@section('title', __('admin.nav.employment'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
@php($geo = \App\Domain\Geo\Support\SriLankaGeo::DISTRICTS)
<h1>{{ __('admin.nav.employment') }}</h1>
<p class="muted">{{ __('admin.employment.intro') }}</p>
<p>
  @foreach (\App\Http\Controllers\Admin\EmploymentController::STATUSES as $st)
    <a href="{{ route('admin.employment.index', ['status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.employment.status_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($page->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.employment.vacancy') }}</th><th>{{ __('admin.employment.pay') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($page as $v)
    <tr>
      <td><code>{{ $v->number }}</code></td>
      <td><strong>{{ $v->title }}</strong><br><span class="muted">{{ $geo[$v->district][app()->getLocale()] ?? $v->district }} · {{ $v->town }} · {{ $v->employment_type }}</span>
        <br><span class="muted prewrap">{{ \Illuminate\Support\Str::limit($v->duties, 400) }}</span>
        @if ($v->staff_note)<br><span class="pill">{{ $v->staff_note }}</span>@endif</td>
      <td>@if ($v->pay_min) LKR {{ \App\Support\Money::format($v->pay_min) }}@if ($v->pay_max) – {{ \App\Support\Money::format($v->pay_max) }}@endif / {{ $v->pay_basis }} @else {{ $v->pay_basis }} @endif</td>
      <td>
        @if ($me->hasPermission($P::ModerationAct))
          <form method="post" action="{{ route('admin.employment.moderate', $v->id) }}">@csrf
            @if ($v->staff_note)
              <button type="submit">{{ __('admin.employment.release') }}</button>
            @elseif (in_array($v->status, ['published', 'paused'], true))
              <label for="n-{{ $v->id }}">{{ __('admin.property.note') }}</label><input id="n-{{ $v->id }}" name="note" maxlength="500" required>
              <button type="submit">{{ __('admin.employment.pause') }}</button>
            @endif
          </form>
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $page])
@endif
@endsection
