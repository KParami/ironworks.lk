@extends('site.layout')
@section('title', __('site.rfq_mine'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.rfq_mine') }}</h1>
<p class="muted">{{ __('site.rfq_intro') }}</p>
<p><a class="btn" href="{{ route('site.rfqs.create') }}">{{ __('site.rfq_new') }}</a></p>
@if ($items === [])
  <p class="card">{{ __('site.rfq_none') }}</p>
@else
  @foreach ($items as $r)
    <article class="card">
      <h2><a href="{{ route('site.rfqs.show', $r['id']) }}">{{ $r['title'] }}</a></h2>
      <p class="muted">{{ $r['number'] }} · {{ __('site.rfq_st_'.$r['status']) }} · {{ trans_choice('site.rfq_quotes', $r['quotes_count'] ?? 0, ['n' => $r['quotes_count'] ?? 0]) }}</p>
    </article>
  @endforeach
@endif
@endsection
