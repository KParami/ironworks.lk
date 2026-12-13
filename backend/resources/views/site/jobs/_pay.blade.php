@php($pay = $v['pay'])
@if ($pay['basis'] === 'negotiable' || $pay['min'] === null){{ __('site.jb_negotiable') }}@else LKR {{ \App\Support\Money::format($pay['min']) }}@if ($pay['max']) – {{ \App\Support\Money::format($pay['max']) }}@endif / {{ __('site.jb_per_'.$pay['basis']) }}@endif
