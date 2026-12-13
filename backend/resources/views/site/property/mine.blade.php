@extends('site.layout')
@section('title', __('site.pr_my'))
@section('noindex', '1')
@section('content')
<h1>{{ __('site.pr_my') }}</h1>
@if ($items === [])
  <p class="card">{{ __('site.pr_no_inquiries') }} <a href="{{ route('site.property.index') }}">{{ __('site.pr_nav') }}</a></p>
@else
  <div class="grid">
  @foreach ($items as $i)
    <article class="card">
      <h2><a href="{{ route('site.property.inquiry', $i['id']) }}">{{ $i['listing']['title'] }}</a></h2>
      <p class="muted">{{ $i['number'] }} · {{ $i['listing']['town'] }} · {{ $i['listing']['owner'] }}</p>
      <p><strong>{{ __('site.pr_iq_'.$i['status']) }}</strong></p>
    </article>
  @endforeach
  </div>
@endif
@endsection
