@extends('layouts.admin')
@section('title', __('admin.nav.settings'))
@section('main_class', 'wide')
@section('content')
<div class="card">
  <h1>{{ __('admin.nav.settings') }}</h1>
  <p>{{ $active ? __('admin.config.live_version', ['version' => $active->version, 'time' => $active->effective_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i')]) : __('admin.config.defaults_live') }}</p>
  <p class="muted">{{ __('admin.config.intro') }}</p>
  @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ConfigDraft))
    <form method="post" action="{{ route('admin.settings.drafts.create') }}">@csrf <button class="primary" type="submit">{{ __('admin.config.new_draft') }}</button></form>
  @endif
</div>

@if ($drafts->isNotEmpty())
<div class="card">
  <h2>{{ __('admin.config.drafts') }}</h2>
  <ul>@foreach ($drafts as $d)<li><a href="{{ route('admin.settings.draft', $d->id) }}">{{ __('admin.state.'.$d->state) }} · {{ $d->author?->name }} · {{ $d->updated_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}</a>@if ($d->note) · {{ $d->note }}@endif</li>@endforeach</ul>
</div>
@endif

<table>
  <thead><tr><th>{{ __('admin.config.setting') }}</th><th>{{ __('admin.config.live_value') }}</th></tr></thead>
  <tbody>
  @foreach ($definitions as $key => $def)
    <tr><td>{{ __('admin.config.keys.'.str_replace('.', '_', $key)) }}<br><code class="muted">{{ $key }}</code></td>
      <td>@include('admin.settings._value', ['def' => $def, 'value' => $values[$key]])</td></tr>
  @endforeach
  </tbody>
</table>

@if ($history->isNotEmpty())
<h2>{{ __('admin.config.history') }}</h2>
<table>
  <thead><tr><th>{{ __('admin.config.version') }}</th><th>{{ __('admin.when') }}</th><th>{{ __('admin.maker') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($history as $h)
    <tr><td>v{{ $h->version }}@if ($active && $h->id === $active->id) <span class="pill">{{ __('admin.config.live') }}</span>@endif</td>
      <td>{{ $h->effective_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}</td>
      <td>{{ $h->author?->name }}</td>
      <td>@if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ConfigDraft) && (! $active || $h->id !== $active->id))
        <form method="post" action="{{ route('admin.settings.drafts.create') }}">@csrf <input type="hidden" name="from_version" value="{{ $h->version }}"><button class="link" type="submit">{{ __('admin.config.restore', ['version' => $h->version]) }}</button></form>
      @endif</td></tr>
  @endforeach
  </tbody>
</table>
@endif
@endsection
