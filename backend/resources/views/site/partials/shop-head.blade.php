{{-- List page header (IW-139): title, one line, search box; current filters ride along as hidden fields. --}}
<section class="mt-hero" aria-labelledby="lh-title">
  <div class="mt-hero-in">
    <h1 id="lh-title">{{ $title }}</h1>
    <p>{{ $intro }}</p>
    <form class="sv-search mt-search" method="get" action="{{ $action }}" role="search">
      <svg class="ic"><use href="#i-search"/></svg>
      <label for="lh-q" class="skip">{{ __('site.search_words') }}</label>
      <input id="lh-q" name="q" maxlength="{{ $max ?? 80 }}" value="{{ $filters['q'] ?? '' }}" placeholder="{{ $placeholder ?? __('site.search_words') }}">
      @foreach ($filters as $k => $v)@if ($k !== 'q' && $k !== 'page' && ! is_array($v) && $v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
      <button type="submit">{{ __('site.search') }}</button>
    </form>
  </div>
  <img src="/img/site/photos/{{ $photo }}.jpg" alt="" width="996" height="496">
</section>
