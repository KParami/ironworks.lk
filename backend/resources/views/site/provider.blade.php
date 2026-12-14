@extends('site.layout')
@section('title', $p['name'])
@section('description', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($p['bio'] ?? ''))) ?: __('site.meta_description'), 155))
@section('content')
<div class="detail">
<div class="d-main">
<div class="card d-hero">
  <div class="d-title"><span class="avatar a{{ crc32($p['name']) % 5 }}">{{ mb_strtoupper(mb_substr($p['name'], 0, 2)) }}</span><h1>{{ $p['name'] }}</h1></div>
  @if ($p['verification'])
    <p><span class="sponsored">✓ {{ __('site.checked_by_team') }}</span>
      {{ __('site.checked_scope', ['scope' => implode(', ', array_map(fn ($x) => __('site.scope_'.$x), $p['verification']['scope'])), 'date' => \Illuminate\Support\Carbon::parse($p['verification']['checked_at'])->timezone('Asia/Colombo')->format('Y-m-d')]) }}</p>
    <p class="muted">{{ __('site.check_meaning') }}</p>
  @else
    <p class="muted">{{ __('site.not_checked') }}</p>
  @endif
  @if ($p['rating']['count'] > 0)<p><strong>★ {{ $p['rating']['average'] }}</strong> · {{ __('site.reviews_count', ['n' => $p['rating']['count']]) }}</p>@endif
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
@if (($p['reviews'] ?? []) !== [])
<div class="card">
  <h2>{{ __('site.reviews') }}</h2>
  <p class="muted">{{ __('site.reviews_note') }}</p>
  @foreach ($p['reviews'] as $rv)
    <p>{{ str_repeat('★', $rv['rating']) }}{{ str_repeat('☆', 5 - $rv['rating']) }} · {{ \Illuminate\Support\Carbon::parse($rv['created_at'])->timezone('Asia/Colombo')->format('Y-m-d') }}
      @if ($rv['body'])<br><span class="prewrap">{{ $rv['body'] }}</span>@endif
      @if ($rv['reply'])<br><span class="muted prewrap">{{ __('site.provider_reply') }}: {{ $rv['reply'] }}</span>@endif</p>
  @endforeach
</div>
@endif
</div>
<aside class="d-side">
<div class="card d-cta">
  <h2>{{ __('site.new_request') }}</h2>
  <p>{{ __('site.contact_note') }}</p>
  @if ($siteUser)<a class="btn" href="{{ route('site.requests.create', ['category' => $p['services'][0]['category'] ?? null]) }}">{{ __('site.new_request') }}</a>
  @else<a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.sign_in') }}</a>@endif
</div>
</aside>
</div>
@include('site.safety._menu', ['type' => 'provider_profile', 'id' => $p['id'], 'ownerId' => $ownerActorId, 'ownerName' => $p['public_name'] ?? ''])
@endsection
