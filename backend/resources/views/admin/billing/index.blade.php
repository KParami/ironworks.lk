@extends('layouts.admin')
@section('title', __('admin.nav.billing'))
@section('main_class', 'wide')
@section('content')
@php($M = \App\Support\Money::class)
<h1>{{ __('admin.nav.billing') }}</h1>
<p class="muted">{{ __('admin.billing.intro') }}</p>
<p>
  @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare))<a href="{{ route('admin.billing.create') }}">{{ __('admin.billing.new_invoice') }}</a> · @endif
  <a href="{{ route('admin.billing.methods') }}">{{ __('admin.billing.methods_title') }}</a> ·
  <a href="{{ route('admin.billing.payments') }}">{{ __('admin.billing.payments_to_check', ['n' => $toCheck]) }}</a> ·
  <a href="{{ route('admin.billing.index') }}">{{ __('admin.finance.all') }}</a> ·
  @foreach (['issued', 'paid', 'cancelled'] as $st)<a href="{{ route('admin.billing.index', ['status' => $st]) }}">{{ __('admin.billing.status_'.$st) }}</a> · @endforeach
  <a href="{{ route('admin.billing.index', ['overdue' => 1]) }}">{{ __('admin.billing.overdue') }}</a>
</p>
@if ($invoices->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.billing.number') }}</th><th>{{ __('admin.billing.bill_to') }}</th><th>{{ __('admin.billing.purpose') }}</th><th>{{ __('admin.billing.total') }}</th><th>{{ __('admin.billing.paid') }}</th><th>{{ __('admin.billing.due') }}</th><th>{{ __('admin.finance.status') }}</th></tr></thead>
  <tbody>
  @foreach ($invoices as $i)
    <tr>
      <td><a href="{{ route('admin.billing.show', $i->id) }}"><code>{{ $i->number }}</code></a></td>
      <td>{{ $i->bill_to['billing_name'] ?? '' }}</td>
      <td>{{ __('admin.billing.purpose_'.$i->purpose) }}</td>
      <td>{{ $M::format($i->total) }}</td><td>{{ $M::format($i->paid_total) }}</td>
      <td>{{ $i->due_on->format('Y-m-d') }}@if ($i->isOverdue()) <span class="pill">{{ __('admin.billing.overdue') }}</span>@endif</td>
      <td>{{ __('admin.billing.status_'.$i->status) }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $invoices])
@endif
@endsection
