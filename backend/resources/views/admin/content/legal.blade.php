@extends('layouts.admin')
@section('title', __('admin.nav.legal'))
@section('main_class', 'wide')
@section('content')
<h1>{{ __('admin.nav.legal') }}</h1>
<p class="muted">{{ __('admin.content.legal_intro') }}</p>
<table>
  <thead><tr><th>{{ __('admin.content.document') }}</th><th>{{ __('admin.content.current') }}</th><th>{{ __('admin.content.draft') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($kinds as $k)
    @php($list = $docs[$k] ?? collect())
    @php($cur = $list->firstWhere('status', 'published'))
    @php($draft = $list->firstWhere('status', 'draft'))
    <tr>
      <td><strong>{{ __('admin.content.kind_'.$k) }}</strong></td>
      <td>@if ($cur)v{{ $cur->version }} · {{ $cur->published_at->timezone('Asia/Colombo')->format('Y-m-d') }}@if ($cur->requires_acceptance) · {{ __('admin.content.accepted_by', ['n' => $accepted[$cur->id] ?? 0]) }}@endif @else<span class="pill">{{ __('admin.content.none') }}</span>@endif</td>
      <td>@if ($draft)v{{ $draft->version }}@else — @endif</td>
      <td><a href="{{ route('admin.content.legal.edit', $k) }}">{{ __('admin.content.edit') }}</a></td>
    </tr>
  @endforeach
  </tbody>
</table>
@endsection
