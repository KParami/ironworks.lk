@extends('site.layout')
@section('title', $o['number'])
@section('noindex', '1')
@section('content')
@php($M = \App\Support\Money::class)
@php($unit = $o['source'] === 'quote' ? '' : __('site.unit_'.$o['unit']))
@php($lines = collect($o['lines'] ?? [])->keyBy('id'))
<p><a href="{{ route('site.materials.mine') }}">← {{ __('site.my_orders') }}</a></p>
<div class="card">
  <h1>{{ $o['product']['name'] }}</h1>
  <p class="muted">{{ $o['number'] }} · {{ $o['supplier_name'] }} · <strong>{{ __('site.ostatus_'.$o['status']) }}</strong>@if ($o['source'] === 'quote') · <a href="{{ route('site.rfqs.show', $o['rfq']['id']) }}">{{ __('site.mq_from_request', ['number' => $o['rfq']['number']]) }}</a>@endif</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <ul>
    @if ($o['source'] === 'product')
      <li>{{ __('site.quantity') }}: {{ $o['quantity'] }} {{ $unit }} · {{ __('site.handed_over') }}: {{ $o['delivered_qty'] }} {{ $unit }}</li>
    @else
      <li>{{ __('site.mq_breakdown', ['items' => $M::format($o['quote']['items_total']), 'loading' => $M::format($o['quote']['loading_fee']), 'discount' => $M::format($o['quote']['discount']), 'tax' => $M::format($o['quote']['tax'])]) }}@if ($o['quote']['tax_note']) ({{ $o['quote']['tax_note'] }})@endif</li>
    @endif
    <li>{{ __('site.goods') }}: LKR {{ $M::format($o['goods_amount']) }}@if ($o['fulfilment'] === 'deliver') · {{ __('site.delivery_fee') }}: LKR {{ $M::format($o['delivery_fee']) }}@endif · <strong>{{ __('site.total') }}: LKR {{ $M::format($o['total']) }}</strong></li>
    <li>{{ $o['fulfilment'] === 'deliver' ? __('site.deliver_to_site') : __('site.collect_myself') }} · {{ $o['site_district']['name'] }}@if ($o['site_area']) · {{ $o['site_area'] }}@endif</li>
    @if ($o['needed_by'])<li>{{ __('site.needed_by') }}: {{ $o['needed_by'] }}</li>@endif
    @if ($o['reason'])<li>{{ __('site.reason') }}: {{ $o['reason'] }}</li>@endif
  </ul>
  <p class="muted">{{ __('site.pay_supplier_directly') }}</p>
  @if ($o['source'] === 'quote')
    <table id="order-lines">
      <thead><tr><th>#</th><th>{{ __('site.mq_item') }}</th><th>{{ __('site.quantity') }}</th><th>{{ __('site.handed_over') }}</th><th>LKR</th></tr></thead>
      <tbody>
      @foreach ($o['lines'] as $l)
        <tr><td>{{ $l['line_no'] }}</td><td>{{ $l['description'] }}@if ($l['offered_spec'])<br><span class="muted">{{ $l['offered_spec'] }}@if ($l['alternative']) · {{ __('site.mq_alternative') }}@endif</span>@endif</td>
          <td>{{ $l['quantity'] }} {{ __('site.unit_'.$l['unit']) }}</td><td>{{ $l['delivered_qty'] }}</td><td>{{ $M::format($l['line_total']) }}</td></tr>
      @endforeach
      </tbody>
    </table>
  @endif
  @if (in_array($o['status'], ['placed', 'confirmed'], true))
    <form method="post" action="{{ route('site.materials.act', [$o['id'], 'cancel']) }}">@csrf
      <label for="reason">{{ __('site.reason_optional') }}</label><input id="reason" name="reason" maxlength="300">
      <button class="link" type="submit">{{ __('site.cancel_order') }}</button>
    </form>
  @endif
  @if (in_array($o['status'], ['delivered', 'disputed'], true) && collect($o['issues'])->where('status', 'open')->isEmpty())
    <form method="post" action="{{ route('site.materials.act', [$o['id'], 'received']) }}">@csrf <button class="btn" type="submit">{{ __('site.received_everything') }}</button></form>
  @endif
</div>

@foreach ($o['deliveries'] as $d)
  @php($dl = $d['line_id'] ? $lines[$d['line_id']] ?? null : null)
  <p class="card">🚚 @if ($dl)#{{ $dl['line_no'] }} {{ $dl['description'] }}: {{ $d['quantity'] }} {{ __('site.unit_'.$dl['unit']) }}@else{{ $d['quantity'] }} {{ $unit }}@endif · {{ \Illuminate\Support\Carbon::parse($d['at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}@if ($d['vehicle']) · {{ $d['vehicle'] }}@endif @if ($d['note']) · {{ $d['note'] }}@endif</p>
@endforeach

@if ($o['issues'] !== [])
  <div class="card">
    <h2>{{ __('site.problems') }}</h2>
    @foreach ($o['issues'] as $i)
      @php($il = $i['line_id'] ? $lines[$i['line_id']] ?? null : null)
      <p><strong>{{ __('site.issue_'.$i['kind']) }}</strong>@if ($il) · #{{ $il['line_no'] }} {{ $il['description'] }}@endif @if ($i['quantity']) ({{ $i['quantity'] }} {{ $il ? __('site.unit_'.$il['unit']) : $unit }})@endif · {{ __('site.wants_'.$i['wants']) }} · {{ __('site.istatus_'.$i['status']) }}<br>
        <span class="prewrap">{{ $i['description'] }}</span>@if ($i['supplier_note'])<br><span class="muted">{{ $o['supplier_name'] }}: {{ $i['supplier_note'] }}</span>@endif</p>
    @endforeach
  </div>
@endif

@if (in_array($o['status'], ['dispatched', 'delivered', 'disputed'], true) || ($o['source'] === 'quote' && in_array($o['status'], ['confirmed', 'preparing', 'ready'], true) && $lines->contains(fn ($l) => $l['delivered_qty'] !== '0')))
  <div class="card">
    <h2>{{ __('site.report_problem') }}</h2>
    <form method="post" action="{{ route('site.materials.act', [$o['id'], 'issue']) }}">@csrf
      @if ($o['source'] === 'quote')
        <label for="iline">{{ __('site.mq_item') }}</label>
        <select id="iline" name="line_id"><option value="">{{ __('site.mq_whole_order') }}</option>@foreach ($o['lines'] as $l)<option value="{{ $l['id'] }}">#{{ $l['line_no'] }} {{ $l['description'] }}</option>@endforeach</select>
      @endif
      <label for="kind">{{ __('site.what_is_wrong') }}</label>
      <select id="kind" name="kind">@foreach (['wrong', 'damaged', 'missing', 'quality', 'other'] as $k)<option value="{{ $k }}">{{ __('site.issue_'.$k) }}</option>@endforeach</select>
      <label for="iq">{{ __('site.how_many_optional') }}</label><input id="iq" name="quantity" inputmode="decimal" pattern="\d{1,11}(\.\d{1,3})?">
      <label for="idesc">{{ __('site.what_happened') }}</label><textarea id="idesc" name="description" rows="3" maxlength="1000" minlength="5" required></textarea>
      <label for="wants">{{ __('site.what_you_want') }}</label>
      <select id="wants" name="wants">@foreach (['replacement', 'refund', 'return', 'other'] as $k)<option value="{{ $k }}">{{ __('site.wants_'.$k) }}</option>@endforeach</select>
      <button class="btn secondary" type="submit">{{ __('site.send') }}</button>
    </form>
  </div>
@endif

<div class="card">
  <h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $o['supplier_name'] }}</strong>
      · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  <form method="post" action="{{ route('site.materials.act', [$o['id'], 'message']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label>
    <textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'material_order', 'id' => $o['id']])
@endsection
