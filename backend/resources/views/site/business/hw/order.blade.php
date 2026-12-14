@extends('site.layout')
@section('title', $o['number'])
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
@php($lkr = fn ($v) => $v === null ? '—' : 'LKR '.\App\Support\Money::format($v))
@php($open = ! in_array($o['status'], ['completed', 'cancelled', 'declined', 'expired'], true))
<div class="card">
  <p class="muted">{{ $o['number'] }}@if ($o['source'] === 'quote') · {{ __('site.mq_from_request', ['number' => $o['rfq']['number']]) }}@endif</p>
  <h1>{{ $o['product']['name'] ?? $o['rfq']['number'] ?? $o['number'] }} <span class="pill">{{ __('site.ostatus_'.$o['status']) }}</span></h1>
  <p>{{ __('site.hw_ordered') }}: {{ $o['quantity'] }} {{ __('site.unit_'.$o['unit']) }} · {{ __('site.handed_over') }}: {{ $o['delivered_qty'] }}</p>
  <p>{{ __('site.goods') }}: {{ $lkr($o['goods_amount']) }} · {{ __('site.delivery_fee') }}: {{ $lkr($o['delivery_fee']) }} · <strong>{{ __('site.total') }}: {{ $lkr($o['total']) }}</strong></p>
  <p>{{ $o['fulfilment'] === 'deliver' ? __('site.deliver_to_site') : __('site.collect_myself') }} · {{ $o['site_district']['name'] ?? '' }}@if ($o['site_area']), {{ $o['site_area'] }}@endif
    @if ($o['needed_by']) · {{ __('site.needed_by') }}: {{ $o['needed_by'] }}@endif</p>
  @if ($o['note'])<p class="prewrap">{{ $o['note'] }}</p>@endif
  @if (($o['rfq']['site_access'] ?? null))<p><strong>{{ __('site.rfq_site') }}:</strong> {{ $o['rfq']['site_access'] }}</p>@endif
  @if ($o['status'] === 'placed' && $o['expires_at'])<p class="muted">{{ __('site.hw_confirm_by', ['time' => \Illuminate\Support\Carbon::parse($o['expires_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i')]) }}</p>@endif
  <p class="muted">{{ __('site.pay_supplier_directly') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror

  @if ($o['status'] === 'placed')
    <div class="bz-actions" id="placed-actions">
      <form method="post" action="{{ route('site.biz.hw.order.act', [$o['id'], 'confirm']) }}">@csrf <button class="btn" type="submit">{{ __('site.hw_confirm') }}</button></form>
      <form method="post" action="{{ route('site.biz.hw.order.act', [$o['id'], 'decline']) }}">@csrf
        <input name="reason" maxlength="300" placeholder="{{ __('site.hw_decline_reason') }}" aria-label="{{ __('site.hw_decline_reason') }}">
        <button class="btn secondary" type="submit">{{ __('site.hw_decline') }}</button></form>
    </div>
  @endif
  @php($next = ['confirmed' => 'preparing', 'preparing' => 'ready', 'ready' => 'dispatched'][$o['status']] ?? null)
  @if ($next)
    <form method="post" action="{{ route('site.biz.hw.order.act', [$o['id'], $next]) }}" id="advance">@csrf <button class="btn secondary" type="submit">{{ __('site.hw_mark_'.$next) }}</button></form>
  @endif
</div>

@if (($o['lines'] ?? []) !== [])
<div class="card"><h2>{{ __('site.mq_item') }}</h2>
  <table class="bz-table"><thead><tr><th>#</th><th>{{ __('site.rfq_line') }}</th><th>{{ __('site.rfq_qty') }}</th><th>{{ __('site.handed_over') }}</th><th>{{ __('site.mq_line_total') }}</th></tr></thead><tbody>
    @foreach ($o['lines'] as $l)<tr><td>{{ $l['line_no'] }}</td><td>{{ $l['description'] }}@if ($l['offered_spec'])<br><span class="muted">{{ $l['offered_spec'] }}</span>@endif</td>
      <td>{{ $l['quantity'] }} {{ __('site.unit_'.$l['unit']) }}</td><td>{{ $l['delivered_qty'] }}</td><td>{{ $lkr($l['line_total']) }}</td></tr>@endforeach
  </tbody></table></div>
@endif

@if (in_array($o['status'], ['confirmed', 'preparing', 'ready', 'dispatched', 'disputed'], true))
<div class="card" id="delivery-form"><h2>{{ __('site.hw_record_handover') }}</h2>
  <form method="post" action="{{ route('site.biz.hw.order.act', [$o['id'], 'deliveries']) }}">@csrf
    <div class="bz-3">
      @if (($o['lines'] ?? []) !== [])
        <div><label for="line_id">{{ __('site.mq_item') }}</label><select id="line_id" name="line_id" required>
          @foreach ($o['lines'] as $l)<option value="{{ $l['id'] }}">{{ $l['line_no'] }}. {{ $l['description'] }}</option>@endforeach</select></div>
      @endif
      <div><label for="quantity">{{ __('site.rfq_qty') }}</label><input id="quantity" name="quantity" inputmode="decimal" required></div>
      <div><label for="vehicle">{{ __('site.hw_vehicle') }}</label><input id="vehicle" name="vehicle" maxlength="30"></div>
      <div><label for="dnote">{{ __('site.bz_note') }}</label><input id="dnote" name="note" maxlength="500"></div>
    </div>
    @error('quantity')<p class="error">{{ $message }}</p>@enderror
    <button class="btn secondary" type="submit">{{ __('site.hw_record_handover') }}</button>
  </form>
</div>
@endif

@if (($o['deliveries'] ?? []) !== [])
<div class="card"><h2>{{ __('site.hw_handovers') }}</h2><ul>
  @foreach ($o['deliveries'] as $d)<li>{{ \Illuminate\Support\Carbon::parse($d['at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }} — {{ $d['quantity'] }}@if ($d['vehicle']) · {{ $d['vehicle'] }}@endif @if ($d['note']) · {{ $d['note'] }}@endif</li>@endforeach
</ul></div>
@endif

@if (($o['issues'] ?? []) !== [])
<div class="card" id="issues"><h2>{{ __('site.problems') }}</h2>
  @foreach ($o['issues'] as $i)
    <div class="bz-issue"><p><strong>{{ __('site.issue_'.$i['kind']) }}</strong>@if ($i['quantity']) · {{ $i['quantity'] }}@endif · {{ __('site.what_you_want') }}: {{ __('site.wants_'.$i['wants']) }} · <span class="pill">{{ __('site.istatus_'.$i['status']) }}</span></p>
      <p class="prewrap">{{ $i['description'] }}</p>@if ($i['supplier_note'])<p class="muted">{{ $i['supplier_note'] }}</p>@endif
      @if ($i['status'] === 'open')
        <form method="post" action="{{ route('site.biz.hw.issue', [$i['id'], 'agree']) }}" class="bz-actions">@csrf
          <input name="note" maxlength="500" placeholder="{{ __('site.bz_note') }}" aria-label="{{ __('site.bz_note') }}">
          <button class="btn" type="submit">{{ __('site.hw_issue_agree') }}</button>
          <button class="btn secondary" type="submit" formaction="{{ route('site.biz.hw.issue', [$i['id'], 'reject']) }}">{{ __('site.hw_issue_reject') }}</button>
        </form>
      @endif
    </div>
  @endforeach
</div>
@endif

<div class="card" id="order-messages"><h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.bz_messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : __('site.bz_customer') }}</strong> · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  <form method="post" action="{{ route('site.biz.hw.order.message', $o['id']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    @error('body')<p class="error">{{ $message }}</p>@enderror
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'material_order', 'id' => $o['id'], 'biz' => true])
@endsection
