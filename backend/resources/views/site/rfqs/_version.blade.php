@php($M = \App\Support\Money::class)
@php($lkr = fn ($v) => $v === null ? '—' : 'LKR '.$M::format($v))
@php($byId = collect($r['items'])->keyBy('id'))
<table>
  <thead><tr><th>#</th><th>{{ __('site.rfq_line') }}</th><th>{{ __('site.rfq_qty') }}</th><th>{{ __('site.mq_unit_price') }}</th><th>{{ __('site.mq_line_total') }}</th></tr></thead>
  <tbody>
  @foreach ($v['lines'] as $l)
    @php($it = $byId[$l['item_id']] ?? null)
    <tr>
      <td>{{ $it['line_no'] ?? '' }}</td>
      <td>{{ $it['description'] ?? '' }}@if ($l['offered_spec'])<br><span class="muted">{{ $l['offered_spec'] }}</span>@endif @if ($l['alternative'])<span class="pill">{{ __('site.mq_alternative') }}</span>@endif</td>
      @if ($l['available'])
        <td>{{ $l['quantity'] }} {{ __('site.unit_'.($it['unit'] ?? 'piece')) }}</td><td>{{ $lkr($l['unit_price']) }}</td><td>{{ $lkr($l['line_total']) }}</td>
      @else
        <td colspan="3" class="muted">{{ __('site.mq_not_available') }}</td>
      @endif
    </tr>
  @endforeach
  </tbody>
</table>
<ul>
  <li>{{ __('site.mq_goods') }}: {{ $lkr($v['items_total']) }}</li>
  <li>{{ __('site.mq_delivery') }}: {{ $lkr($v['delivery_fee']) }} · {{ __('site.mq_loading') }}: {{ $lkr($v['loading_fee']) }}</li>
  <li>{{ __('site.mq_discount') }}: {{ $lkr($v['discount']) }} · {{ __('site.mq_tax') }}: {{ $lkr($v['tax']) }}@if ($v['tax_note']) ({{ $v['tax_note'] }})@endif</li>
  <li><strong>{{ __('site.mq_total') }}: {{ $lkr($v['total']) }}</strong></li>
  <li>{{ __('site.mq_valid_until') }}: {{ $v['valid_until'] }} · {{ __('site.mq_available_from') }}: {{ $v['available_from'] }} · {{ __('site.rfq_ful_'.$v['fulfilment']) }}</li>
</ul>
@if ($v['notes'])<p class="prewrap">{{ $v['notes'] }}</p>@endif
