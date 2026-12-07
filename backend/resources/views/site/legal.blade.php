@extends('site.layout')
@section('title', $doc['title'])
@section('content')
<p><a href="{{ route('site.help') }}">← {{ __('site.help') }}</a></p>
<article class="legal">
  <h1>{{ $doc['title'] }}</h1>
  <p class="muted">{{ __('site.legal_version', ['v' => $doc['version'], 'date' => \Illuminate\Support\Carbon::parse($doc['published_at'])->timezone('Asia/Colombo')->format('Y-m-d')]) }}</p>
  @unless ($doc['translated'])<p class="notice" role="note">{{ __('site.legal_english_only') }}</p>@endunless
  <div class="legal-body">{!! nl2br(e($doc['body'])) !!}</div>
</article>
@if ($all->count() > 1)
<nav aria-label="{{ __('site.legal') }}"><ul>@foreach ($all as $d)@if ($d['kind'] !== $doc['kind'])<li><a href="{{ route('site.legal', $d['kind']) }}">{{ $d['title'] }}</a></li>@endif @endforeach</ul></nav>
@endif
@endsection
