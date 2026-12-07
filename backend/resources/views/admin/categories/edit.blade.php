@extends('layouts.admin')
@section('title', $c->code)
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
<p><a href="{{ route('admin.categories.index') }}">← {{ __('admin.nav.categories') }}</a></p>
<h1><code>{{ $c->code }}</code> {{ $c->label() }}</h1>
<p class="muted">@if ($c->parent){{ $c->parent->code }} {{ $c->parent->label() }} · @endif{{ __('admin.categories.module_'.$c->module) }} · {{ $c->role }} · {{ $c->verification_level }}</p>
<p class="muted">{{ __('admin.categories.edit_help') }}</p>
<form method="post" action="{{ route('admin.categories.update', $c->id) }}">@csrf
  @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $l => $name)
    <label for="title-{{ $l }}">{{ __('admin.categories.title_in', ['lang' => $name]) }}</label>
    <input id="title-{{ $l }}" name="title[{{ $l }}]" lang="{{ $l }}" maxlength="120" value="{{ old('title.'.$l, $c->title[$l] ?? '') }}" @if ($l === 'en') required @endif>
    @error('title.'.$l)<p class="error">{{ $message }}</p>@enderror
    <label for="syn-{{ $l }}">{{ __('admin.categories.synonyms_in', ['lang' => $name]) }}</label>
    <input id="syn-{{ $l }}" name="synonyms[{{ $l }}]" lang="{{ $l }}" maxlength="500" value="{{ old('synonyms.'.$l, implode(', ', $c->synonyms[$l] ?? [])) }}">
  @endforeach
  <label for="enabled">{{ __('admin.categories.state') }}</label>
  <select id="enabled" name="enabled"><option value="1" @selected($c->enabled)>{{ __('admin.billing.on') }}</option><option value="0" @selected(! $c->enabled)>{{ __('admin.billing.off') }}</option></select>
  <label for="reviewed">{{ __('admin.categories.reviewed') }}</label>
  <select id="reviewed" name="titles_reviewed"><option value="0" @selected(! $c->titles_reviewed)>{{ __('admin.categories.not_reviewed') }}</option><option value="1" @selected($c->titles_reviewed)>{{ __('admin.categories.reviewed_yes') }}</option></select>
  @if ($me->hasPermission($P::ContentPublish))<button class="primary" type="submit">{{ __('admin.ads.save') }}</button>@endif
</form>
@endsection
