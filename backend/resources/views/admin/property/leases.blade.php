@extends('layouts.admin')
@section('title', __('admin.property.leases'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.property.leases') }}</h1>
<p class="muted">{{ __('admin.property.leases_intro') }}</p>
<p><a href="{{ route('admin.property.index') }}">← {{ __('admin.nav.property') }}</a></p>
<p>
  @foreach ($statuses as $st)
    <a href="{{ route('admin.property.leases', ['status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.property.lease_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
  @endforeach
</p>
@if ($page->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.property.listing') }}</th><th>{{ __('admin.property.dates') }}</th><th>{{ __('admin.property.terms_version') }}</th></tr></thead>
  <tbody>
  @foreach ($page as $l)
    <tr><td><code>{{ $l->number }}</code></td><td>{{ $l->listing->number }} · {{ $l->listing->title }}</td>
      <td>{{ $l->start_date->toDateString() }} → {{ $l->end_date->toDateString() }}</td><td>v{{ $l->terms_version }}</td></tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $page])
@endif
@endsection
