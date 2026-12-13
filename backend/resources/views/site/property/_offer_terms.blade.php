@php($M = \App\Support\Money::class)
<ul>
  <li>{{ __('site.ls_unit') }}: {{ $o['unit'] }}</li>
  <li>{{ __('site.ls_period') }}: {{ $o['start_date'] }} → {{ $o['end_date'] }}</li>
  <li>{{ __('site.pr_rent') }}: LKR {{ $M::format($o['rent']) }} / {{ __('site.pr_per_'.$o['rent_period']) }}</li>
  <li>{{ __('site.ls_schedule') }}: {{ $o['payment_schedule'] }}</li>
  <li>{{ __('site.pr_deposit') }}: {{ $o['deposit'] ? 'LKR '.$M::format($o['deposit']) : '—' }} · {{ __('site.pr_advance') }}: {{ $o['advance'] ? 'LKR '.$M::format($o['advance']) : '—' }}</li>
  @foreach (['fees', 'inclusions', 'restrictions', 'maintenance', 'renewal', 'conditions'] as $f)
    @if ($o[$f])<li>{{ __('site.ls_'.$f) }}: <span class="prewrap">{{ $o[$f] }}</span></li>@endif
  @endforeach
  @if ($o['notice_days'])<li>{{ __('site.pr_notice') }}: {{ $o['notice_days'] }}</li>@endif
  <li>{{ __('site.ls_valid_until') }}: {{ $o['valid_until'] }}</li>
</ul>
