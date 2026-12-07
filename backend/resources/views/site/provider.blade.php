@extends('site.layout')
@section('title', $p['name'])
@section('content')
<div class="card">
  <h1>{{ $p['name'] }}</h1>
  @if ($p['verification'])
    <p><span class="sponsored">✓ {{ __('site.checked_by_team') }}</span>
      {{ __('site.checked_scope', ['scope' => implode(', ', array_map(fn ($x) => __('site.scope_'.$x), $p['verification']['scope'])), 'date' => \Illuminate\Support\Carbon::parse($p['verification']['checked_at'])->timezone('Asia/Colombo')->format('Y-m-d')]) }}</p>
    <p class="muted">{{ __('site.check_meaning') }}</p>
  @else
    <p class="muted">{{ __('site.not_checked') }}</p>
  @endif
  @if ($p['bio'])<p class="prewrap" lang="{{ $p['bio_locale'] }}">{{ $p['bio'] }}</p>@endif
  <p>
    @if ($p['years_experience'] !== null){{ __('site.years', ['n' => $p['years_experience']]) }} · @endif
    @if ($p['team_size'] !== null){{ __('site.team', ['n' => $p['team_size']]) }} · @endif
    @if ($p['base_district']){{ __('site.based_in', ['district' => $p['base_district']['name']]) }}@endif
  </p>
</div>
<div class="card">
  <h2>{{ __('site.services') }}</h2>
  <ul>@foreach ($p['services'] as $s)<li><strong>{{ $s['title'] }}</strong> — @include('site._price', ['s' => $s])@if ($s['note'])<br><span class="muted">{{ $s['note'] }}</span>@endif</li>@endforeach</ul>
  <h2>{{ __('site.areas') }}</h2>
  <p>{{ collect($p['districts'])->pluck('name')->implode(', ') }}</p>
</div>
<div class="card">
  <p>{{ __('site.contact_note') }}</p>
  @if ($siteUser)<a class="btn" href="{{ route('site.requests.create', ['category' => $p['services'][0]['category'] ?? null]) }}">{{ __('site.new_request') }}</a>
  @else<a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.sign_in') }}</a>@endif
</div>
@endsection
