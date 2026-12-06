@extends('layouts.admin')
@section('title', __('admin.nav.approvals'))
@section('main_class', 'wide')
@section('content')
<div class="card">
  <h1>{{ __('admin.nav.approvals') }}</h1>
  <p class="muted">{{ __('admin.two_person_rule') }}</p>
</div>
@forelse ($pending as $r)
  <div class="card">
    <p><strong>{{ __('admin.change.'.$r->payload['action'], ['role' => __('admin.roles.'.$r->payload['role'])]) }}</strong> → {{ $r->target?->name }}</p>
    <p>{{ __('admin.proposed_by', ['name' => $r->maker?->name, 'time' => $r->created_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i')]) }}</p>
    <p>{{ __('admin.reason') }}: {{ $r->reason }}</p>
    @if ($mayDecide($r))
      <form method="post" action="{{ route('admin.approvals.approve', $r->id) }}">
        @csrf
        <label for="note-a-{{ $r->id }}">{{ __('admin.note_optional') }}</label>
        <input id="note-a-{{ $r->id }}" name="note" maxlength="500">
        <button class="primary" type="submit">{{ __('admin.approve') }}</button>
      </form>
      <form method="post" action="{{ route('admin.approvals.reject', $r->id) }}">
        @csrf
        <label for="note-r-{{ $r->id }}">{{ __('admin.reject_reason') }}</label>
        <input id="note-r-{{ $r->id }}" name="note" minlength="5" maxlength="500" required>
        <button class="primary" type="submit">{{ __('admin.reject') }}</button>
      </form>
    @elseif ($r->maker_staff_id === $me->id)
      <p class="muted">{{ __('admin.waiting_other_person') }}</p>
      <form method="post" action="{{ route('admin.approvals.cancel', $r->id) }}">@csrf <button class="link" type="submit">{{ __('admin.withdraw') }}</button></form>
    @else
      <p class="muted">{{ __('admin.cannot_decide') }}</p>
    @endif
  </div>
@empty
  <p class="muted">{{ __('admin.no_pending') }}</p>
@endforelse

@if ($recent->isNotEmpty())
<h2>{{ __('admin.recent_decisions') }}</h2>
<table>
  <thead><tr><th>{{ __('admin.change_label') }}</th><th>{{ __('admin.status') }}</th><th>{{ __('admin.maker') }}</th><th>{{ __('admin.checker') }}</th><th>{{ __('admin.when') }}</th></tr></thead>
  <tbody>
  @foreach ($recent as $r)
    <tr>
      <td>{{ __('admin.change.'.$r->payload['action'], ['role' => __('admin.roles.'.$r->payload['role'])]) }} → {{ $r->target?->name }}</td>
      <td>{{ __('admin.state.'.$r->state) }}</td>
      <td>{{ $r->maker?->name }}</td>
      <td>{{ $r->checker?->name ?? '—' }}</td>
      <td>{{ $r->decided_at?->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
@endif
@endsection
