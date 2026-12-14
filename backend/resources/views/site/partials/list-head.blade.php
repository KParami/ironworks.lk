{{-- List page header (IW-050w): dark band with the title, a short line and a sample picture (see /img/site/README.txt). --}}
<section class="lhead" aria-labelledby="lh-title">
  <div class="lh-text">
    <p class="eyebrow">{{ $kicker ?? __('site.home_cats_kicker') }}</p>
    <h1 id="lh-title">{{ $title }}</h1>
    @if (($intro ?? '') !== '')<p>{{ $intro }}</p>@endif
  </div>
  @if (($photo ?? null) !== null)<div class="lh-ph" aria-hidden="true"><img src="/img/site/photos/{{ $photo }}.jpg" alt="" width="640" height="320"></div>@endif
</section>
