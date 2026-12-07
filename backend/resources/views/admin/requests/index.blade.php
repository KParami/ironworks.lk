@extends('layouts.admin')
@section('title', __('admin.nav.requests'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
<h1>{{ __('admin.nav.requests') }}</h1>
<p class="muted">{{ __('admin.requests.intro') }}</p>
<p>
  @foreach (\App\Http\Controllers\Admin\RequestController::STATUSES as $st)
    <a href="{{ route('admin.requests.index', ['status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.requests.status_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($requests->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.requests.what') }}</th><th>{{ __('admin.providers.districts') }}</th><th>{{ __('admin.requests.quotes') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($requests as $r)
    <tr>
      <td><code>{{ $r->number }}</code><br><span class="muted">{{ $r->created_at->timezone('Asia/Colombo')->format('Y-m-d H:i') }}</span></td>
      <td><strong>{{ $r->title }}</strong><br>{{ $r->category->label() }}<br><span class="muted prewrap">{{ \Illuminate\Support\Str::limit($r->description, 300) }}</span>
        @if ($r->hidden_reason)<br><span class="pill">{{ __('admin.requests.hidden_label') }}: {{ $r->hidden_reason }}</span>@endif</td>
      <td>{{ \App\Domain\Geo\Support\SriLankaGeo::DISTRICTS[$r->district][app()->getLocale()] ?? $r->district }}@if ($r->area) · {{ $r->area }}@endif</td>
      <td>{{ $r->quotes_count }}</td>
      <td>
        @if ($me->hasPermission($P::ModerationAct))
          <form method="post" action="{{ route('admin.requests.hide', $r->id) }}">@csrf
            @if ($r->hidden_at)
              <input type="hidden" name="hide" value="0"><button type="submit">{{ __('admin.providers.show') }}</button>
            @else
              <input type="hidden" name="hide" value="1"><label for="r-{{ $r->id }}">{{ __('admin.ads.stop_reason') }}</label><input id="r-{{ $r->id }}" name="reason" maxlength="300" required>
              <button type="submit">{{ __('admin.providers.hide') }}</button>
            @endif
          </form>
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $requests])
@endif
@endsection
