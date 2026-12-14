@extends('layouts.admin')
@section('title', __('admin.nav.categories'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.nav.categories') }}</h1>
<p class="muted">{{ __('admin.categories.intro') }}</p>
@if ($canOrder && $q === '')<p class="muted">{{ __('admin.categories.order_help') }}</p>@endif
@if ($toReview > 0)<p class="pill">{{ __('admin.categories.to_review', ['n' => $toReview]) }}</p>@endif
<form method="get" action="{{ route('admin.categories.index') }}">
  <label for="q">{{ __('admin.categories.search') }}</label><input id="q" name="q" value="{{ $q }}" maxlength="60">
  <button type="submit">{{ __('admin.categories.search') }}</button>
</form>
@foreach ($families as $f)
  @if ($q === '' || $f->children->isNotEmpty())
  <div class="card">
    <h2><a href="{{ route('admin.categories.edit', $f->id) }}"><code>{{ $f->code }}</code> {{ $f->label() }}</a>
      @unless ($f->enabled)<span class="pill">{{ __('admin.billing.off') }}</span>@endunless
      @if ($canOrder && $q === '')@include('admin.categories._move', ['item' => $f, 'first' => $loop->first, 'last' => $loop->last])@endif</h2>
    <table>
      <thead><tr><th>{{ __('admin.categories.code') }}</th><th>English</th><th>සිංහල</th><th>தமிழ்</th><th>{{ __('admin.categories.module') }}</th><th>{{ __('admin.categories.state') }}</th>@if ($canOrder && $q === '')<th>{{ __('admin.categories.order') }}</th>@endif</tr></thead>
      <tbody>
      @foreach ($f->children as $c)
        <tr>
          <td><a href="{{ route('admin.categories.edit', $c->id) }}"><code>{{ $c->code }}</code></a></td>
          <td>{{ $c->title['en'] ?? '' }}</td><td>{{ $c->title['si'] ?? '' }}</td><td>{{ $c->title['ta'] ?? '' }}</td>
          <td>{{ __('admin.categories.module_'.$c->module) }}</td>
          <td>{{ $c->enabled ? __('admin.billing.on') : __('admin.billing.off') }}@unless ($c->titles_reviewed) · {{ __('admin.categories.not_reviewed') }}@endunless</td>
          @if ($canOrder && $q === '')<td>@include('admin.categories._move', ['item' => $c, 'first' => $loop->first, 'last' => $loop->last])</td>@endif
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
  @endif
@endforeach
@endsection
