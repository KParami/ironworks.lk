@extends('site.layout')
@section('title', __('site.pr_saved'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.pr_saved') }}</h1>
@if ($items === [])
  <p class="card">{{ __('site.pr_saved_none') }} <a href="{{ route('site.property.index') }}">{{ __('site.pr_nav') }}</a></p>
@else
  @foreach ($items as $s)
    <div class="card">
      <h2><a href="{{ route('site.property.index', $s->filters) }}">{{ $s->name }}</a></h2>
      <p class="muted">{{ $s->alerts ? __('site.pr_alerts_on') : __('site.pr_alerts_off') }}</p>
      <form method="post" action="{{ route('site.property.search-act', [$s->id, $s->alerts ? 'alerts-off' : 'alerts-on']) }}" class="inline">@csrf <button class="link" type="submit">{{ $s->alerts ? __('site.pr_alerts_stop') : __('site.pr_alerts_start') }}</button></form>
      <form method="post" action="{{ route('site.property.search-act', [$s->id, 'delete']) }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.pr_delete_search') }}</button></form>
    </div>
  @endforeach
@endif
@endsection
