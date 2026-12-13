@extends('layouts.admin')
@section('title', __('admin.nav.property'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
@php($M = \App\Support\Money::class)
<h1>{{ __('admin.nav.property') }}</h1>
<p class="muted">{{ __('admin.property.intro') }}</p>
<p><a href="{{ route('admin.property.leases') }}">{{ __('admin.property.leases') }} →</a></p>
<p>
  @foreach (\App\Http\Controllers\Admin\PropertyController::STATUSES as $st)
    <a href="{{ route('admin.property.index', ['status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.property.status_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($items === [])<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.property.listing') }}</th><th>{{ __('admin.property.price') }}</th><th>{{ __('admin.property.owner') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($items as $l)
    <tr>
      <td><code>{{ $l['number'] }}</code></td>
      <td><strong>{{ $l['title'] }}</strong><br><span class="muted">{{ $l['category']['title'] }} · {{ $l['district']['name'] }} · {{ $l['town'] }} · {{ $l['floor_area'] }} {{ $l['area_unit'] }}</span>
        <br><span class="muted prewrap">{{ \Illuminate\Support\Str::limit($l['description'], 400) }}</span>
        @if ($l['staff_note'])<br><span class="pill">{{ $l['staff_note'] }}</span>@endif</td>
      <td>@if ($l['price']['rent']) LKR {{ $M::format($l['price']['rent']) }} / {{ __('admin.property.per_'.$l['price']['period']) }} @else {{ __('admin.property.per_negotiable') }} @endif</td>
      <td>{{ $l['owner']['name'] }}<br><span class="muted">{{ $l['owner']['verification'] ? __('admin.property.verified') : __('admin.property.not_verified') }}</span></td>
      <td>
        @if ($me->hasPermission($P::ModerationAct))
          @foreach (['submitted' => ['approve', 'changes', 'reject'], 'published' => ['pause', 'changes', 'reject'], 'paused' => ['unpause', 'changes', 'reject']][$status] ?? [] as $act)
            <form method="post" action="{{ route('admin.property.moderate', [$l['id'], $act]) }}">@csrf
              @if (in_array($act, ['changes', 'reject', 'pause'], true))
                <label for="n-{{ $act }}-{{ $l['id'] }}">{{ __('admin.property.note') }}</label><input id="n-{{ $act }}-{{ $l['id'] }}" name="note" maxlength="500" required>
              @endif
              <button type="submit">{{ __('admin.property.act_'.$act) }}</button>
            </form>
          @endforeach
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $page])
@endif
@endsection
