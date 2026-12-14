@extends('site.layout')
@section('title', $p['name'] ?? __('site.hw_add_product'))
@section('noindex', '1')
@section('content')
@include('site.business.hw._nav')
<h1>{{ $p['name'] ?? __('site.hw_add_product') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($p && $p['hidden_reason'])<div class="notice">{{ __('site.hw_hidden') }}: {{ $p['hidden_reason'] }}</div>@endif

@if ($p)
<div class="card" id="publish-card">
  <p>{{ $p['published'] ? __('site.hw_is_published') : __('site.hw_is_draft') }}</p>
  <form method="post" action="{{ route('site.biz.hw.product.publish', $p['id']) }}">@csrf
    <input type="hidden" name="published" value="{{ $p['published'] ? 0 : 1 }}">
    <button class="btn {{ $p['published'] ? 'secondary' : '' }}" type="submit">{{ $p['published'] ? __('site.hw_unpublish') : __('site.hw_publish') }}</button>
  </form>
</div>
@endif

<div class="card">
  @php($v = fn (string $k, $d = null) => old($k, $p[$k] ?? $d))
  <form method="post" action="{{ $p ? route('site.biz.hw.product.update', $p['id']) : route('site.biz.hw.product.store') }}">@csrf
    <label for="category">{{ __('site.hw_type') }}</label>
    <select id="category" name="category" required><option value="">—</option>
      @foreach ($families as $f)<optgroup label="{{ $f['title'] }}">@foreach ($f['children'] as $c)<option value="{{ $c['code'] }}" @selected(old('category', $p['category']['code'] ?? '') === $c['code'])>{{ $c['title'] }}</option>@endforeach</optgroup>@endforeach
    </select>
    @error('category')<p class="error">{{ $message }}</p>@enderror
    <label for="name">{{ __('site.hw_name') }}</label><input id="name" name="name" required minlength="3" maxlength="120" value="{{ $v('name') }}">
    @error('name')<p class="error">{{ $message }}</p>@enderror
    <label for="description">{{ __('site.hw_description') }}</label><textarea id="description" name="description" rows="4" required minlength="10" maxlength="3000">{{ $v('description') }}</textarea>
    @error('description')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-3">
      <div><label for="brand">{{ __('site.brand') }}</label><input id="brand" name="brand" maxlength="60" value="{{ $v('brand') }}"></div>
      <div><label for="sku">{{ __('site.hw_sku') }}</label><input id="sku" name="sku" maxlength="40" value="{{ $v('sku') }}"></div>
    </div>
    <div class="bz-3">
      @foreach ($attributes as $a)
        <div><label for="attr-{{ $a }}">{{ __('site.attr_'.$a) }}</label><input id="attr-{{ $a }}" name="attributes[{{ $a }}]" maxlength="60" value="{{ old('attributes.'.$a, ((array) ($p['attributes'] ?? []))[$a] ?? '') }}"></div>
      @endforeach
    </div>
    <div class="bz-3">
      <div><label for="unit">{{ __('site.hw_unit') }}</label><select id="unit" name="unit" required>@foreach ($units as $u)<option value="{{ $u }}" @selected($v('unit', 'piece') === $u)>{{ __('site.unit_'.$u) }}</option>@endforeach</select></div>
      <div><label for="pricing">{{ __('site.hw_pricing') }}</label><select id="pricing" name="pricing"><option value="fixed" @selected($v('pricing', 'fixed') === 'fixed')>{{ __('site.hw_pricing_fixed') }}</option><option value="quote" @selected($v('pricing') === 'quote')>{{ __('site.ask_for_price') }}</option></select></div>
      <div><label for="price">{{ __('site.hw_price') }}</label><input id="price" name="price" inputmode="decimal" value="{{ $v('price') }}"></div>
    </div>
    @error('price')<p class="error">{{ $message }}</p>@enderror
    <div class="bz-3">
      <div><label for="min_order">{{ __('site.min_order') }}</label><input id="min_order" name="min_order" inputmode="decimal" value="{{ $v('min_order', '1') }}"></div>
      <div><label for="low_stock_at">{{ __('site.hw_low_stock_at') }}</label><input id="low_stock_at" name="low_stock_at" inputmode="decimal" value="{{ $v('low_stock_at') }}"></div>
    </div>
    <div class="bz-3">
      <div><label for="district">{{ __('site.district') }}</label><select id="district" name="district" required><option value="">—</option>
        @foreach ($districts as $code => $d)<option value="{{ $code }}" @selected(old('district', $p['district']['code'] ?? '') === $code)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
      <div><label for="area">{{ __('site.area') }}</label><input id="area" name="area" maxlength="60" value="{{ $v('area') }}"></div>
    </div>
    <input type="hidden" name="collect" value="0">
    <label><input type="checkbox" name="collect" value="1" @checked(old('collect', $p['collect'] ?? true))> {{ __('site.hw_collect') }}</label>
    <div class="bz-3">
      <div><label for="delivery_fee">{{ __('site.delivery_fee') }} (LKR)</label><input id="delivery_fee" name="delivery_fee" inputmode="decimal" value="{{ $v('delivery_fee') }}"></div>
      <div><label for="delivery_note">{{ __('site.hw_delivery_note') }}</label><input id="delivery_note" name="delivery_note" maxlength="500" value="{{ $v('delivery_note') }}"></div>
    </div>
    <p class="muted">{{ __('site.bz_no_contact') }}</p>
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>

@if ($p)
<div class="card" id="stock-card">
  <h2>{{ __('site.hw_stock') }}: {{ $p['stock'] }} {{ __('site.unit_'.$p['unit']) }}</h2>
  <p class="muted">{{ __('site.hw_stock_help') }}</p>
  <form method="post" action="{{ route('site.biz.hw.product.stock', $p['id']) }}">@csrf
    <div class="bz-3">
      <div><label for="change">{{ __('site.hw_change') }}</label><input id="change" name="change" inputmode="decimal" required placeholder="+20 / -2"></div>
      <div><label for="reason">{{ __('site.hw_reason') }}</label><select id="reason" name="reason">@foreach (['restock', 'adjust', 'return', 'damaged', 'count'] as $r)<option value="{{ $r }}">{{ __('site.hw_reason_'.$r) }}</option>@endforeach</select></div>
      <div><label for="note">{{ __('site.bz_note') }}</label><input id="note" name="note" maxlength="300"></div>
    </div>
    @error('change')<p class="error">{{ $message }}</p>@enderror
    <button class="btn secondary" type="submit">{{ __('site.hw_update_stock') }}</button>
  </form>
  @if ($moves !== [])
    <table class="bz-table"><thead><tr><th>{{ __('site.hw_when') }}</th><th>{{ __('site.hw_change') }}</th><th>{{ __('site.hw_balance') }}</th><th>{{ __('site.hw_reason') }}</th></tr></thead><tbody>
      @foreach (array_reverse($moves) as $m)
        <tr><td>{{ \Illuminate\Support\Carbon::parse($m['at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}</td><td>{{ $m['change'] }}</td><td>{{ $m['balance'] }}</td>
          <td>{{ __('site.hw_reason_'.$m['reason']) }}@if ($m['note']) — {{ $m['note'] }}@endif</td></tr>
      @endforeach
    </tbody></table>
  @endif
</div>
@endif
@endsection
