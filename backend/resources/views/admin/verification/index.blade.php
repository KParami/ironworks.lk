@extends('layouts.admin')
@section('title', __('admin.nav.verification'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.nav.verification') }}</h1>
<p class="muted">{{ __('admin.verification.intro') }}</p>
<p>
  @foreach (['waiting', 'mine', 'decided'] as $v)
    <a href="{{ route('admin.verification.index', ['view' => $v]) }}" @if ($view === $v) aria-current="page" @endif>{{ __('admin.verification.view_'.$v) }}</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($cases->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.verification.profile') }}</th><th>{{ __('admin.verification.role') }}</th><th>{{ __('admin.verification.status') }}</th><th>{{ __('admin.verification.submitted') }}</th><th>{{ __('admin.verification.documents') }}</th><th>{{ __('admin.verification.reviewer') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($cases as $c)
    <tr>
      <td>{{ $c->actor?->organization?->displayName() ?? $c->actor?->user?->profile?->display_name ?? '—' }}</td>
      <td>{{ __('admin.roles_market.'.$c->role) }}</td>
      <td>{{ __('admin.verification.status_'.$c->status) }}</td>
      <td>{{ $c->submitted_at?->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') ?? '—' }}</td>
      <td>{{ $c->documents_count }}</td>
      <td>{{ $c->assignee?->name ?? '—' }}</td>
      <td><a href="{{ route('admin.verification.show', $c->id) }}">{{ __('admin.verification.open') }}</a></td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $cases])
@endif
@endsection
