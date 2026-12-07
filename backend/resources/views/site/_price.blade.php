{{-- One service's price as the provider stated it (CAT-03: hourly is never compared with fixed). --}}
@php($amt = $s['price_amount'] !== null ? 'LKR '.\App\Support\Money::format($s['price_amount']) : null)
@switch($s['price_basis'])
  @case('fixed'){{ __('site.price_fixed', ['amount' => $amt]) }}@break
  @case('starting'){{ __('site.price_starting', ['amount' => $amt]) }}@break
  @case('hourly'){{ __('site.price_hourly', ['amount' => $amt]) }}@break
  @case('daily'){{ __('site.price_daily', ['amount' => $amt]) }}@break
  @case('per_unit'){{ __('site.price_per_unit', ['amount' => $amt, 'unit' => $s['unit']]) }}@break
  @default{{ __('site.price_quote') }}
@endswitch
