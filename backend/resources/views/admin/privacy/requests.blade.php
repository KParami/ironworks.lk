@extends('layouts.admin')
@section('title', __('admin.nav.privacy_requests'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.nav.privacy_requests') }}</h1>
<p class="muted">{{ __('admin.privacy_requests.intro') }}</p>
<p>
  <a href="{{ route('admin.privacy.requests') }}" @if ($open) aria-current="page" @endif>{{ __('admin.privacy_requests.open') }}</a> ·
  <a href="{{ route('admin.privacy.requests', ['view' => 'closed']) }}" @if (! $open) aria-current="page" @endif>{{ __('admin.privacy_requests.closed_list') }}</a>
</p>
@if ($requests->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.privacy_requests.type') }}</th><th>{{ __('admin.privacy_requests.status') }}</th><th>{{ __('admin.privacy_requests.received') }}</th><th>{{ __('admin.privacy_requests.due') }}</th><th>{{ __('admin.privacy_requests.assigned') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($requests as $r)
    <tr>
      <td>{{ __('admin.privacy_requests.type_'.$r->type) }}</td>
      <td>{{ __('admin.privacy_requests.status_'.$r->status) }}</td>
      <td>{{ $r->created_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d') }}</td>
      <td>{{ $r->due_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d') }}@if ($open && $r->due_at->isPast()) <span class="pill">{{ __('admin.privacy_requests.overdue') }}</span>@endif</td>
      <td>{{ $r->assignee?->name ?? '—' }}</td>
      <td><a href="{{ route('admin.privacy.requests.show', $r->id) }}">{{ __('admin.privacy_requests.open_one') }}</a></td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $requests])
@endif
@endsection
