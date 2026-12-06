@extends('layouts.admin')
@section('title', __('admin.nav.audit'))
@section('main_class', 'wide')
@section('content')
<div class="card">
  <h1>{{ __('admin.nav.audit') }}</h1>
  <p class="muted">{{ __('admin.audit_intro') }}</p>
  <form method="get" action="{{ route('admin.audit.index') }}" class="row">
    <div><label for="action">{{ __('admin.action_starts_with') }}</label><input id="action" name="action" value="{{ $action }}" maxlength="80" placeholder="staff."></div>
    <div><button class="primary" type="submit">{{ __('admin.search') }}</button></div>
  </form>
</div>
@if ($events->isEmpty())
  <p class="muted">{{ __('admin.empty') }}</p>
@else
<table>
  <thead><tr><th>#</th><th>{{ __('admin.when') }}</th><th>{{ __('admin.action') }}</th><th>{{ __('admin.who') }}</th><th>{{ __('admin.subject') }}</th><th>{{ __('admin.details') }}</th></tr></thead>
  <tbody>
  @foreach ($events as $e)
    <tr>
      <td>{{ $e->seq }}</td>
      <td>{{ $e->occurred_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i:s') }}</td>
      <td>{{ $e->action }}</td>
      <td>{{ $e->actor_type }}@if ($e->actor_id) <code>{{ substr($e->actor_id, 0, 8) }}</code>@endif</td>
      <td>{{ $e->subject_type }}@if ($e->subject_id) <code>{{ substr($e->subject_id, 0, 8) }}</code>@endif</td>
      <td><code>{{ json_encode($e->metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $events])
@endif
@endsection
