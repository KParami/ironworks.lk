@extends('site.layout')
@section('title', __('site.help'))
@section('content')
<h1>{{ __('site.help') }}</h1>
<p><a href="{{ route('site.help') }}" @if ($audience === null) aria-current="true" @endif>{{ __('site.help_all') }}</a> ·
   <a href="{{ route('site.help', ['for' => 'customer']) }}" @if ($audience === 'customer') aria-current="true" @endif>{{ __('site.help_customers') }}</a> ·
   <a href="{{ route('site.help', ['for' => 'provider']) }}" @if ($audience === 'provider') aria-current="true" @endif>{{ __('site.help_providers') }}</a></p>
@forelse ($articles as $a)
  <details class="card" id="{{ $a['slug'] }}"><summary><strong>{{ $a['title'] }}</strong></summary><p>{!! nl2br(e($a['body'])) !!}</p></details>
@empty
  <p class="muted">{{ __('site.help_empty') }}</p>
@endforelse
@if ($legal->isNotEmpty())
  <h2>{{ __('site.legal') }}</h2>
  <ul>@foreach ($legal as $d)<li><a href="{{ route('site.legal', $d['kind']) }}">{{ $d['title'] }}</a></li>@endforeach</ul>
@endif
@endsection
