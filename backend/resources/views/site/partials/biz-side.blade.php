{{-- Side menu for "My business" pages (IW-130): same place and look as the personal menu, one group per selling role. --}}
@php
  $bizCtx = request()->attributes->get(\App\Support\ActorContext::class);
  $bizActor = $bizCtx?->actor;
  $bizName = $bizActor === null ? __('site.pt_nav')
      : ($bizActor->owner_type === \App\Domain\Identity\Enums\OwnerType::Organization ? $bizActor->organization?->displayName() : ($bizActor->user?->profile?->display_name ?? __('site.pt_personal')));
  $bizRoles = $bizActor === null ? [] : collect(\App\Support\Portal\BizMenu::roles($bizActor))->all();
  $bizMenu = \App\Support\Portal\BizMenu::items($bizRoles, [
      'MATERIAL_SUPPLIER' => $siteMaterials, 'TOOL_RENTAL_PROVIDER' => $siteRentals, 'LABOUR_PROVIDER' => $siteLabour,
      'PROPERTY_PROVIDER' => $siteProperty, 'EMPLOYER' => $siteJobs,
  ], $bizCtx !== null && \App\Domain\Portal\Support\PortalRoles::actorsFor($bizCtx->user)->count() > 1);
@endphp
<aside class="dash-side" aria-label="{{ __('site.pt_nav') }}">
  <div class="dash-me"><span class="av lg">{{ mb_strtoupper(mb_substr($bizName ?: 'B', 0, 1)) }}</span>
    <div><strong>{{ $bizName }}</strong><small>{{ __('site.pt_nav') }}</small></div></div>
  <nav class="dash-nav">
    @foreach ($bizMenu as $item)
      @if ($item['head'] ?? false)
        <p class="dash-group">{{ $item['label'] }}</p>
      @else
        <a href="{{ route($item['route']) }}" @if (request()->routeIs(...$item['match'])) aria-current="page" @endif><svg class="ic"><use href="#{{ $item['icon'] }}"/></svg>{{ $item['label'] }}</a>
      @endif
    @endforeach
  </nav>
  <a class="dash-biz" href="{{ route('site.account') }}"><svg class="ic"><use href="#i-home"/></svg>{{ __('site.my_account') }}</a>
</aside>
