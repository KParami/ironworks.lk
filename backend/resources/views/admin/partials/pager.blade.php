{{-- Minimal accessible pager (no inline styles or scripts: admin CSP). --}}
@if ($paginator->hasPages())
<nav class="pager" aria-label="{{ __('admin.pages') }}">
  @if ($paginator->previousPageUrl())<a href="{{ $paginator->previousPageUrl() }}" rel="prev">← {{ __('admin.previous') }}</a>@endif
  <span class="muted">{{ __('admin.page_of', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
  @if ($paginator->nextPageUrl())<a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('admin.next') }} →</a>@endif
</nav>
@endif
