@extends('layouts.admin')
@section('title', __('admin.nav.safety'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
@php($C = \App\Http\Controllers\Admin\SafetyController::class)
<h1>{{ __('admin.nav.safety') }}</h1>
<p class="muted">{{ __('admin.safety.intro') }}</p>
<p>
  @foreach ($C::FILTERS as $f)
    <a href="{{ route('admin.safety.index', ['status' => $f]) }}" @if ($filter === $f) aria-current="page" @endif>{{ __('admin.safety.filter_'.$f) }}@if ($f === 'open') ({{ $openCount }})@endif</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($page->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.safety.reported') }}</th><th>{{ __('admin.safety.reason') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($page as $r)
    <tr>
      <td><code>{{ $r->number }}</code>@if ($r->urgent)<br><span class="pill">{{ __('admin.safety.urgent') }}</span>@endif
        <br><span class="muted">{{ $r->created_at->timezone('Asia/Colombo')->format('Y-m-d H:i') }}</span></td>
      <td><strong>{{ __('admin.safety.type_'.$r->target_type) }}</strong>: {{ $C::summary($r) }}
        <br><span class="muted"><code>{{ $r->target_id }}</code></span>
        @if ($r->target_actor_id)<br>{{ __('admin.safety.owner') }}: {{ \App\Domain\Rentals\Services\RentalPresenter::providerName($r->target_actor_id) }}
          · {{ __('admin.safety.open_against', ['n' => $perTarget[$r->target_actor_id] ?? 0]) }}@endif
        <br><span class="muted">{{ __('admin.safety.by') }}: {{ \App\Domain\Rentals\Services\RentalPresenter::providerName($r->reporter_actor_id) }}</span></td>
      <td>{{ __('admin.safety.reason_'.$r->reason) }}
        @if ($r->details)<br><span class="prewrap">{{ $r->details }}</span>@endif
        @if ($r->context)<br><span class="muted">{{ __('admin.safety.context') }}: <code>{{ $r->context }}</code></span>@endif
        @if ($r->evidence)
          <details><summary>{{ __('admin.safety.evidence', ['n' => count($r->evidence)]) }}</summary>
            <p class="muted">{{ __('admin.safety.evidence_note') }}</p>
            @foreach ($r->evidence as $m)
              <p><strong>{{ __('admin.safety.from_'.$m['from']) }}</strong> · {{ \Illuminate\Support\Carbon::parse($m['at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
            @endforeach
          </details>
        @endif
        @if ($r->resolution_note)<br><span class="pill">{{ __('admin.safety.filter_'.$r->status) }}: {{ $r->resolution_note }}</span>@endif</td>
      <td>
        @if ($me->hasPermission($P::ModerationAct) && in_array($r->status, \App\Domain\Trust\Models\SafetyReport::OPEN, true))
          @if ($r->status === 'open')
            <form method="post" action="{{ route('admin.safety.take', $r->id) }}">@csrf <button type="submit">{{ __('admin.safety.take') }}</button></form>
          @else
            <p class="muted">{{ __('admin.safety.reviewing') }}</p>
          @endif
          <form method="post" action="{{ route('admin.safety.resolve', $r->id) }}">@csrf
            <label for="o-{{ $r->id }}">{{ __('admin.safety.outcome') }}</label>
            <select id="o-{{ $r->id }}" name="outcome"><option value="actioned">{{ __('admin.safety.filter_actioned') }}</option><option value="dismissed">{{ __('admin.safety.filter_dismissed') }}</option></select>
            <label for="n-{{ $r->id }}">{{ __('admin.property.note') }}</label><input id="n-{{ $r->id }}" name="note" maxlength="1000" required>
            <button type="submit">{{ __('admin.safety.resolve') }}</button>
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
