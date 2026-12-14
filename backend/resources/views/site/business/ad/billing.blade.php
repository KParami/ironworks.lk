@extends('site.layout')
@section('title', __('site.adw_invoices'))
@section('noindex', '1')
@section('content')
@include('site.business.ad._nav')
<h1>{{ __('site.adw_invoices') }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@forelse ($invoices as $i)
  <a class="card bz-row" href="{{ route('site.biz.invoice', $i['id']) }}" id="inv-{{ $i['id'] }}">
    <span><strong>{{ $i['number'] }}</strong><br><span class="muted">{{ $i['issued_on'] }} · {{ __('site.adw_due', ['date' => $i['due_on']]) }} · LKR {{ \App\Support\Money::format($i['total']) }}</span></span>
    <span class="pill {{ $i['status'] === 'paid' ? 'ok' : '' }}">{{ $i['overdue'] ? __('site.adw_overdue') : __('site.adw_inv_'.$i['status']) }}</span>
  </a>
@empty
  <div class="card" id="invoices-empty"><p>{{ __('site.adw_no_invoices') }}</p></div>
@endforelse
<div class="card" id="billing-profile"><h2>{{ __('site.adw_billing_details') }}</h2>
  <p class="muted">{{ __('site.adw_billing_help') }}</p>
  <form method="post" action="{{ route('site.biz.billing.profile') }}">@csrf
    <label for="billing_name">{{ __('site.adw_billing_name') }}</label><input id="billing_name" name="billing_name" required minlength="2" maxlength="160" value="{{ old('billing_name', $profile['billing_name']) }}">
    @error('billing_name')<p class="error">{{ $message }}</p>@enderror
    <label for="billing_email">{{ __('site.adw_billing_email') }}</label><input id="billing_email" name="billing_email" type="email" maxlength="190" value="{{ old('billing_email', $profile['billing_email']) }}">
    <label for="address">{{ __('site.adw_address') }}</label><textarea id="address" name="address" rows="2" maxlength="500">{{ old('address', $profile['address']) }}</textarea>
    <label for="tax_id">{{ __('site.adw_tax_id') }}</label><input id="tax_id" name="tax_id" maxlength="40" value="{{ old('tax_id', $profile['tax_id']) }}">
    @error('tax_id')<p class="error">{{ $message }}</p>@enderror
    <button class="btn" type="submit">{{ __('site.save') }}</button>
  </form>
</div>
@endsection
