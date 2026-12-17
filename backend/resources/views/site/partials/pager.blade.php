{{-- List pager (IW-124). Visitors not signed in get a short preview and a sign-in prompt instead of more pages. --}}
@if (! empty($preview))
  <div class="guest-more">
    <p>{{ __('site.guest_more', ['shown' => $preview['shown'], 'total' => $preview['total']]) }}</p>
    <a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.guest_more_cta') }}</a>
  </div>
@else
  <p>
    @if ($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">← {{ __('site.previous') }}</a>@endif
    @if ($page->nextPageUrl()) <a href="{{ $page->nextPageUrl() }}">{{ __('site.next') }} →</a>@endif
  </p>
@endif
