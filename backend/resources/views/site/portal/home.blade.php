@extends('site.layout')
@section('title', __('site.pt_title'))
@section('noindex', '1')
@section('content')
@php
  $active = collect($sections)->where('status', 'active')->count();
  $kpis = collect($sections)->filter(fn ($x) => $x['on'])->flatMap(fn ($x) => $x['stats'])->filter(fn ($st) => ($st['n'] ?? null) !== null)->take(4)->values();
@endphp
<section class="biz-hero">
  <div class="pt-head">
    <div>
      <p class="eyebrow pt-kicker">{{ __('site.pt_title') }}</p>
      <h1>{{ $profileName }} <span class="pill">{{ $business ? __('site.pt_business') : __('site.pt_personal') }}</span></h1>
      <p class="biz-sub">{{ __('site.dash_biz_sub', ['n' => $active, 'all' => count($sections)]) }}</p>
    </div>
    <div class="biz-btns">
      @if ($otherProfiles)<a class="btn ghost-w" href="{{ route('site.portal.choose') }}">{{ __('site.pt_switch') }}</a>@endif
      <a class="btn accent" href="{{ route('site.portal.start') }}" id="add-role"><svg class="ic"><use href="#i-plus"/></svg>{{ __('site.ss_add_more') }}</a>
    </div>
  </div>
  @if ($kpis->isNotEmpty())
    <dl class="biz-kpis">@foreach ($kpis as $st)<div><dt>{{ __('site.pt_st_'.$st['key']) }}</dt><dd>{{ $st['n'] }}</dd></div>@endforeach</dl>
  @endif
</section>
@if ($suspended)<div class="notice" role="status">{{ __('site.pt_suspended') }}</div>@endif

<div class="pt-grid">
  @foreach ($sections as $sec)
    <section class="card pt-section biz-card" id="section-{{ $sec['role'] }}" aria-labelledby="h-{{ $sec['role'] }}">
      <div class="card-head"><span class="ibox lg t{{ $loop->index % 6 }}"><svg class="ic"><use href="#{{ \App\Support\SiteIcons::role($sec['role']) }}"/></svg></span><h2 id="h-{{ $sec['role'] }}">{{ __('site.pt_role_'.$sec['role']) }}</h2></div>
      <p class="chip {{ $sec['status'] === 'active' ? 'ok' : 'wait' }}">{{ __('site.pt_status_'.$sec['status']) }}</p>
      @if ($sec['status'] !== 'active')<p class="muted">{{ __('site.pt_pending_body') }}</p>@endif
      @if (! $sec['on'])
        <p class="muted" id="off-{{ $sec['role'] }}">{{ __('site.pt_module_off') }}</p>
      @else
        <dl class="pt-stats">
          @foreach ($sec['stats'] as $st)
            <div class="pt-stat" id="stat-{{ $st['key'] }}"><dt>{{ __('site.pt_st_'.$st['key']) }}</dt><dd>{{ $st['n'] ?? '—' }}</dd></div>
          @endforeach
        </dl>
        @if ($sec['role'] === 'SERVICE_PROVIDER')
          <p class="pt-links" id="links-SERVICE_PROVIDER"><a href="{{ route('site.biz.requests') }}">{{ __('site.bz_requests') }}</a>
            <a href="{{ route('site.biz.quotes') }}">{{ __('site.bz_quotes') }}</a><a href="{{ route('site.biz.profile') }}">{{ __('site.bz_profile') }}</a></p>
        @elseif ($sec['role'] === 'MATERIAL_SUPPLIER')
          <p class="pt-links" id="links-MATERIAL_SUPPLIER"><a href="{{ route('site.biz.hw.products') }}">{{ __('site.hw_products') }}</a>
            <a href="{{ route('site.biz.hw.orders') }}">{{ __('site.hw_orders') }}</a><a href="{{ route('site.biz.hw.boq') }}">{{ __('site.hw_boq') }}</a>
            <a href="{{ route('site.biz.hw.boq.quotes') }}">{{ __('site.hw_boq_quotes') }}</a></p>
        @elseif ($sec['role'] === 'TOOL_RENTAL_PROVIDER')
          <p class="pt-links" id="links-TOOL_RENTAL_PROVIDER"><a href="{{ route('site.biz.rt.items') }}">{{ __('site.rt_items') }}</a>
            <a href="{{ route('site.biz.rt.bookings') }}">{{ __('site.rt_bookings') }}</a></p>
        @elseif ($sec['role'] === 'LABOUR_PROVIDER')
          <p class="pt-links" id="links-LABOUR_PROVIDER"><a href="{{ route('site.biz.lb.feed') }}">{{ __('site.lw_feed') }}</a>
            <a href="{{ route('site.biz.lb.offers') }}">{{ __('site.lw_offers') }}</a><a href="{{ route('site.biz.lb.workers') }}">{{ __('site.lw_workers') }}</a></p>
        @elseif ($sec['role'] === 'PROPERTY_PROVIDER')
          <p class="pt-links" id="links-PROPERTY_PROVIDER"><a href="{{ route('site.biz.pr.listings') }}">{{ __('site.prw_places') }}</a>
            <a href="{{ route('site.biz.pr.inquiries') }}">{{ __('site.prw_inquiries') }}</a><a href="{{ route('site.biz.pr.leases') }}">{{ __('site.prw_leases') }}</a></p>
        @elseif ($sec['role'] === 'EMPLOYER')
          <p class="pt-links" id="links-EMPLOYER"><a href="{{ route('site.biz.em.vacancies') }}">{{ __('site.emw_vacancies') }}</a>
            <a href="{{ route('site.biz.em.vacancy.new') }}">{{ __('site.emw_new') }}</a></p>
        @elseif ($sec['role'] === 'ADVERTISER')
          <p class="pt-links" id="links-ADVERTISER"><a href="{{ route('site.biz.ads') }}">{{ __('site.adw_ads') }}</a></p>
        @else
          <p class="muted">{{ __('site.pt_web_soon') }}</p>
        @endif
      @endif
    </section>
  @endforeach
  @if ($unpaid !== null)
    <section class="card pt-section biz-card" id="section-billing" aria-labelledby="h-billing">
      <div class="card-head"><span class="ibox accent"><svg class="ic"><use href="#i-invoice"/></svg></span><h2 id="h-billing">{{ __('site.pt_billing') }}</h2></div>
      <dl class="pt-stats"><div class="pt-stat" id="stat-unpaid_invoices"><dt>{{ __('site.pt_st_unpaid_invoices') }}</dt><dd>{{ $unpaid }}</dd></div></dl>
      <p class="pt-links" id="links-billing"><a href="{{ route('site.biz.billing') }}">{{ __('site.adw_invoices') }}</a><a href="{{ route('site.biz.safety.blocks') }}" id="biz-blocks">{{ __('site.sf_blocked_accounts') }}</a><a href="{{ route('site.biz.ads') }}">{{ __('site.adw_ads') }}</a></p>
    </section>
  @endif
</div>
@endsection
