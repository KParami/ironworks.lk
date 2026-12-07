@extends('layouts.admin')
@section('title', __('admin.nav.help'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.nav.help') }}</h1>
<p class="muted">{{ __('admin.content.help_intro') }}</p>
@if ($errors->any())@foreach ($errors->all() as $e)<p class="error">{{ $e }}</p>@endforeach @endif
@foreach ($articles->push(null) as $a)
  <details class="card" @if ($a === null) open @endif>
    <summary>@if ($a)<strong>{{ $a->title['en'] ?? $a->slug }}</strong> <code>{{ $a->slug }}</code> · {{ $a->published ? __('admin.content.published_label') : __('admin.content.hidden_label') }}@else{{ __('admin.content.new_article') }}@endif</summary>
    <form method="post" action="{{ $a ? route('admin.content.help.update', $a->id) : route('admin.content.help.store') }}">@csrf
      @php($id = $a?->id ?? 'new')
      <label for="slug-{{ $id }}">{{ __('admin.content.slug') }}</label><input id="slug-{{ $id }}" name="slug" maxlength="60" pattern="[a-z0-9][a-z0-9-]*" value="{{ $a?->slug }}" required>
      <label for="aud-{{ $id }}">{{ __('admin.content.audience') }}</label>
      <select id="aud-{{ $id }}" name="audience">@foreach (['all', 'customer', 'provider'] as $au)<option value="{{ $au }}" @selected(($a?->audience ?? 'all') === $au)>{{ __('admin.content.audience_'.$au) }}</option>@endforeach</select>
      @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $l => $name)
        <label for="t-{{ $id }}-{{ $l }}">{{ __('admin.content.title_in', ['lang' => $name]) }}</label><input id="t-{{ $id }}-{{ $l }}" name="title[{{ $l }}]" lang="{{ $l }}" maxlength="160" value="{{ $a?->title[$l] ?? '' }}" @if ($l === 'en') required @endif>
        <label for="b-{{ $id }}-{{ $l }}">{{ __('admin.content.body_in', ['lang' => $name]) }}</label><textarea id="b-{{ $id }}-{{ $l }}" name="body[{{ $l }}]" lang="{{ $l }}" rows="5" @if ($l === 'en') required @endif>{{ $a?->body[$l] ?? '' }}</textarea>
      @endforeach
      <label for="so-{{ $id }}">{{ __('admin.content.sort') }}</label><input id="so-{{ $id }}" name="sort_order" type="number" min="0" max="999" value="{{ $a?->sort_order ?? 100 }}">
      <label for="pub-{{ $id }}">{{ __('admin.content.published_label') }}</label>
      <select id="pub-{{ $id }}" name="published"><option value="1" @selected($a?->published)>{{ __('admin.billing.on') }}</option><option value="0" @selected(! $a?->published)>{{ __('admin.billing.off') }}</option></select>
      <button type="submit">{{ __('admin.content.save') }}</button>
    </form>
  </details>
@endforeach
@endsection
