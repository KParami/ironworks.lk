@extends('layouts.admin')
@section('title', __('admin.content.kind_'.$kind))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
@php($src = $draft ?? $current)
<p><a href="{{ route('admin.content.legal') }}">← {{ __('admin.nav.legal') }}</a></p>
<h1>{{ __('admin.content.kind_'.$kind) }}</h1>
<p class="muted">{{ __('admin.content.legal_edit_help') }}</p>
@if ($current)<p>{{ __('admin.content.current') }}: v{{ $current->version }} · {{ $current->published_at->timezone('Asia/Colombo')->format('Y-m-d H:i') }}</p>@endif
@if ($draft)
  <div class="card">
    <p><strong>{{ __('admin.content.draft') }} v{{ $draft->version }}</strong>@if ($draft->change_note) — {{ $draft->change_note }}@endif</p>
    @if ($unknown !== [])<p class="error">{{ __('admin.content.unknown_placeholders', ['list' => implode(', ', $unknown)]) }}</p>@endif
    @if ($missing !== [])<p class="error">{{ __('admin.content.missing_settings', ['list' => implode(', ', $missing)]) }}</p>@endif
    @if ($me->hasPermission($P::ContentPublish) && $draft->drafted_by_staff_id !== $me->id)
      <form method="post" action="{{ route('admin.content.legal.publish', $draft->id) }}">@csrf <button class="primary" type="submit">{{ __('admin.content.publish') }}</button></form>
    @else
      <p class="muted">{{ __('admin.content.waiting_other') }}</p>
    @endif
  </div>
@endif
<p class="muted">{{ __('admin.content.placeholders_help') }} <code>{{ $placeholderList }}</code></p>
<form method="post" action="{{ route('admin.content.legal.save', $kind) }}">@csrf
  @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $l => $name)
    <label for="t-{{ $l }}">{{ __('admin.content.title_in', ['lang' => $name]) }}</label>
    <input id="t-{{ $l }}" name="title[{{ $l }}]" lang="{{ $l }}" maxlength="120" value="{{ old('title.'.$l, $src?->title[$l] ?? '') }}" @if ($l === 'en') required @endif>
    <label for="b-{{ $l }}">{{ __('admin.content.body_in', ['lang' => $name]) }}</label>
    <textarea id="b-{{ $l }}" name="body[{{ $l }}]" lang="{{ $l }}" rows="14" @if ($l === 'en') required @endif>{{ old('body.'.$l, $src?->body[$l] ?? '') }}</textarea>
  @endforeach
  <label for="ra">{{ __('admin.content.requires_acceptance') }}</label>
  <select id="ra" name="requires_acceptance"><option value="1" @selected($src?->requires_acceptance ?? in_array($kind, ['terms', 'privacy'], true))>{{ __('admin.billing.on') }}</option><option value="0" @selected(! ($src?->requires_acceptance ?? in_array($kind, ['terms', 'privacy'], true)))>{{ __('admin.billing.off') }}</option></select>
  <label for="cn">{{ __('admin.content.change_note') }}</label><input id="cn" name="change_note" maxlength="500" value="{{ old('change_note', $draft?->change_note) }}">
  @if ($errors->any())@foreach ($errors->all() as $e)<p class="error">{{ $e }}</p>@endforeach @endif
  <button type="submit">{{ __('admin.content.save_draft') }}</button>
</form>
@endsection
