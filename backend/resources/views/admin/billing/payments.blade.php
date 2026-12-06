@extends('layouts.admin')
@section('title', __('admin.billing.payments_title'))
@section('main_class', 'wide')
@section('content')
@php($M = \App\Support\Money::class)
<h1>{{ __('admin.billing.payments_title') }}</h1>
<p class="muted">{{ __('admin.billing.payments_intro') }}</p>
@if ($payments->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@endif
@foreach ($payments as $p)
  <div class="card">
    <p><strong>{{ $p->invoice?->number }}</strong> · {{ $p->invoice?->bill_to['billing_name'] ?? '' }} · {{ __('admin.billing.method_'.$p->method) }} · LKR {{ $M::format($p->amount) }} · {{ $p->paid_on->format('Y-m-d') }}</p>
    <p>{{ __('admin.finance.reference') }}: <code>{{ $p->reference }}</code> · {{ __('admin.billing.pstatus_'.$p->status) }}@if ($p->checker) · {{ __('admin.billing.checked_by', ['name' => $p->checker->name]) }}@endif</p>
    @if ($p->slip_file_id)<p><a href="{{ route('admin.billing.payments.slip', $p->id) }}" target="_blank" rel="noopener noreferrer">{{ __('admin.billing.view_slip') }}</a></p>@endif
    @php($stage = $p->status === 'submitted' ? 'check' : 'approve')
    @php($allowed = $stage === 'check' ? $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare) : ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove) && $p->checked_by_staff_id !== $me->id))
    @if ($allowed)
      <form method="post" action="{{ route('admin.billing.payments.decide', $p->id) }}">@csrf
        <input type="hidden" name="stage" value="{{ $stage }}">
        <label for="note-{{ $p->id }}">{{ __('admin.billing.staff_note') }}</label><input id="note-{{ $p->id }}" name="note" maxlength="500">
        <label for="msg-{{ $p->id }}">{{ __('admin.billing.message_to_payer') }}</label><input id="msg-{{ $p->id }}" name="message" maxlength="500">
        <button class="primary" type="submit" name="ok" value="1">{{ $stage === 'check' ? __('admin.billing.matches_statement') : __('admin.billing.approve_payment') }}</button>
        <button type="submit" name="ok" value="0">{{ __('admin.billing.reject_payment') }}</button>
      </form>
    @else
      <p class="muted">{{ $stage === 'approve' ? __('admin.billing.waiting_other_person') : '' }}</p>
    @endif
  </div>
@endforeach
@include('admin.partials.pager', ['paginator' => $payments])
@endsection
