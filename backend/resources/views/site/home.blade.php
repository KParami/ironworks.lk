@extends('site.layout')
@section('content')
<section class="hero">
  <h1>{{ __('site.hero_title') }}</h1>
  <p>{{ __('site.hero_body') }}</p>
  @if ($siteUser)
    <a class="btn" href="{{ route('site.account') }}">{{ __('site.my_account') }}</a>
  @else
    <a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.sign_in_cta') }}</a>
  @endif
  <p class="muted">{{ __('site.no_app_needed') }}</p>
</section>

@if ($ads !== [])
  <section aria-label="{{ __('site.sponsored') }}" class="grid">
    @foreach ($ads as $ad)
      <article class="card">
        @if ($ad['link_url'])<a class="ad" href="{{ route('site.ad', $ad['campaign_id']) }}" rel="sponsored noopener">@else<div class="ad">@endif
          <img src="{{ route('api.v1.ads.creative', ['campaignId' => $ad['campaign_id']], false) }}" alt="{{ $ad['headline'] }}" width="{{ $ad['width'] }}" height="{{ $ad['height'] }}" loading="lazy">
          <p><span class="sponsored">{{ __('site.sponsored') }}</span></p>
          <h2>{{ $ad['headline'] }}</h2>
          @if ($ad['body'] !== '')<p>{{ $ad['body'] }}</p>@endif
        @if ($ad['link_url'])</a>@else</div>@endif
      </article>
    @endforeach
  </section>
@endif

<section class="grid">
  <div class="card"><h2>{{ __('site.find_title') }}</h2><p>{{ __('site.find_body') }}</p></div>
  <div class="card"><h2>{{ __('site.offer_title') }}</h2><p>{{ __('site.offer_body') }}</p></div>
  <div class="card"><h2>{{ __('site.trust_title') }}</h2><p>{{ __('site.trust_body') }}</p></div>
</section>
@endsection
