@extends('site.layout')
@section('title', $r['title'])
@section('noindex', '1')
@section('content')
@include('site.business.lb._nav')
<div class="card">
  <p class="muted">{{ $r['number'] }} · {{ __('site.lab_status_'.$r['status']) }}</p>
  <h1>{{ $r['title'] }}</h1>
  <p class="prewrap">{{ $r['description'] }}</p>
  <ul>@foreach ($r['positions'] as $p)<li>{{ $p['quantity'] }} × {{ $p['title'] }}</li>@endforeach</ul>
  <p>{{ $r['district']['name'] }}@if ($r['area']), {{ $r['area'] }}@endif · {{ $r['start_date'] }} → {{ $r['end_date'] }}@if ($r['hours']) · {{ $r['hours'] }}@endif
    @if ($r['shift']) · {{ __('site.lab_shift_'.$r['shift']) }}@endif @if ($r['urgent']) · {{ __('site.lab_urgent') }}@endif @if ($r['long_term']) · {{ __('site.lab_long_term') }}@endif</p>
  @if ($r['budget_day_rate'])<p>{{ __('site.lab_budget') }}: LKR {{ \App\Support\Money::format($r['budget_day_rate']) }} {{ __('site.per_day') }}</p>@endif
  @if ($r['qualifications'])<p>{{ __('site.lab_qualifications') }}: {{ $r['qualifications'] }}</p>@endif
  @if ($r['provides'] !== [])<p>{{ __('site.lab_provides') }}: {{ collect($r['provides'])->map(fn ($x) => __('site.lab_prov_'.$x))->implode(', ') }}</p>@endif
  @if ($r['facilities'])<p>{{ __('site.lab_facilities') }}: {{ $r['facilities'] }}</p>@endif
  @if ($r['safety'])<p>{{ __('site.lab_safety') }}: {{ $r['safety'] }}</p>@endif
  <p class="muted">{{ __('site.bz_customer_private') }}</p>
</div>

@if ($offer)
<div class="card" id="my-offer"><h2>{{ __('site.lw_your_offer') }} <span class="pill">{{ __('site.lw_ostatus_'.$offer['status']) }}</span></h2>
  <ul>@foreach ($offer['workers'] as $ow)<li>{{ $ow['name'] }} · {{ $ow['skill_title'] }} · LKR {{ \App\Support\Money::format($ow['day_rate']) }} {{ __('site.per_day') }}</li>@endforeach</ul>
  <p>{{ __('site.lw_per_day_all') }}: LKR {{ \App\Support\Money::format($offer['day_total']) }} · {{ __('site.lab_total_all_days') }}: <strong>LKR {{ \App\Support\Money::format($offer['total']) }}</strong> · {{ __('site.valid_until', ['date' => $offer['valid_until']]) }}</p>
  <p class="bz-actions">
    @if ($offer['status'] === 'accepted')<a href="{{ route('site.biz.lb.work', $r['id']) }}" id="go-work">{{ __('site.lab_work') }}</a>@endif
    @if ($offer['status'] === 'active')<form method="post" action="{{ route('site.biz.lb.withdraw', $offer['id']) }}">@csrf <button class="link" type="submit">{{ __('site.bz_withdraw') }}</button></form>@endif
  </p>
</div>
@endif

@if ($r['status'] === 'open' && (! $offer || in_array($offer['status'], ['active', 'withdrawn'], true)))
<div class="card" id="offer-form"><h2>{{ $offer ? __('site.bz_revise_quote') : __('site.lw_send_offer') }}</h2>
  @if ($workers === [])
    <p>{{ __('site.lw_need_workers') }} <a href="{{ route('site.biz.lb.worker.new') }}">{{ __('site.lw_add_worker') }}</a></p>
  @else
  <p class="muted">{{ __('site.lw_offer_help') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @error('rows')<p class="error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('site.biz.lb.offer', $r['id']) }}">@csrf
    @php($slots = min(50, max(1, collect($r['positions'])->sum('quantity'))))
    @php($prev = collect($offer['workers'] ?? [])->values())
    @for ($i = 0; $i < min($slots, 20); $i++)
      @php($pw = $prev[$i] ?? null)
      <fieldset class="bz-svc"><legend>{{ __('site.lab_worker') }} {{ $i + 1 }}</legend>
        <select name="rows[{{ $i }}][worker_id]" aria-label="{{ __('site.lab_worker') }}"><option value="">—</option>
          @foreach ($workers as $w)<option value="{{ $w['id'] }}" @selected(old("rows.$i.worker_id", $pw['worker_id'] ?? '') === $w['id'])>{{ $w['name'] }}</option>@endforeach</select>
        <select name="rows[{{ $i }}][skill]" aria-label="{{ __('site.lab_skill') }}">
          @foreach ($r['positions'] as $p)<option value="{{ $p['skill'] }}" @selected(old("rows.$i.skill", $pw['skill'] ?? '') === $p['skill'])>{{ $p['title'] }}</option>@endforeach</select>
        <input name="rows[{{ $i }}][day_rate]" inputmode="decimal" placeholder="{{ __('site.lw_day_rate') }}" aria-label="{{ __('site.lw_day_rate') }}" value="{{ old("rows.$i.day_rate", $pw['day_rate'] ?? '') }}">
      </fieldset>
    @endfor
    <div class="bz-3"><div><label for="valid_until">{{ __('site.mq_valid_until') }}</label><input id="valid_until" type="date" name="valid_until" required value="{{ old('valid_until', $offer['valid_until'] ?? $r['start_date']) }}"></div></div>
    <label for="terms">{{ __('site.lw_terms') }}</label><textarea id="terms" name="terms" rows="3" maxlength="1000">{{ old('terms', $offer['terms'] ?? '') }}</textarea>
    <p class="muted">{{ __('site.bz_no_contact') }}</p>
    <button class="btn" type="submit">{{ $offer ? __('site.bz_revise_quote') : __('site.lw_send_offer') }}</button>
  </form>
  @endif
</div>
@endif
@if ($offer)@include('site.safety._conversation', ['kind' => 'labour_offer', 'id' => $offer['id'], 'biz' => true])@endif
@endsection
