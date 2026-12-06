@extends('layouts.admin')
@section('title', __('admin.nav.support'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.nav.support') }}</h1>
<p class="muted">{{ __('admin.support.intro') }}</p>
<p>{{ __('admin.support.open_count', ['n' => $stats['open']]) }} · {{ __('admin.support.csat_30', ['avg' => $stats['rated'] > 0 ? number_format($stats['rated'], 1) : '—']) }}</p>
<p>
  @foreach (['unassigned', 'mine', 'waiting_user', 'escalated', 'late', 'resolved'] as $v)
    <a href="{{ route('admin.support.index', ['view' => $v]) }}" @if ($view === $v) aria-current="page" @endif>{{ __('admin.support.view_'.$v) }}</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($tickets->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.support.reference') }}</th><th>{{ __('admin.support.subject') }}</th><th>{{ __('admin.support.type') }}</th><th>{{ __('admin.support.priority') }}</th><th>{{ __('admin.support.status') }}</th><th>{{ __('admin.support.due') }}</th><th>{{ __('admin.support.assignee') }}</th></tr></thead>
  <tbody>
  @foreach ($tickets as $t)
    <tr>
      <td><a href="{{ route('admin.support.show', $t->id) }}"><code>{{ $t->reference }}</code></a></td>
      <td>{{ \Illuminate\Support\Str::limit($t->subject, 60) }}@if ($t->escalated) <span class="pill">{{ __('admin.support.escalated_pill') }}</span>@endif</td>
      <td>{{ __('admin.support.type_'.$t->type) }}</td>
      <td>{{ __('admin.support.priority_'.$t->priority) }}</td>
      <td>{{ __('admin.support.status_'.$t->status) }}</td>
      <td>
        @php($due = $t->first_response_at === null ? $t->first_response_due_at : $t->resolution_due_at)
        {{ $due->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}
        @if (in_array($t->status, ['open', 'pending_user'], true) && $due->isPast()) <span class="pill">{{ __('admin.support.late') }}</span>@endif
      </td>
      <td>{{ $t->assignee?->name ?? '—' }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $tickets])
@endif
@endsection
