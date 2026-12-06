@extends('layouts.admin')
@section('title', __('admin.nav.finance'))
@section('main_class', 'wide')
@section('content')
@php($M = \App\Support\Money::class)
<h1>{{ __('admin.nav.finance') }}</h1>
<p class="muted">{{ __('admin.finance.intro') }}</p>
<form method="get" action="{{ route('admin.finance.index') }}" class="row">
  <div><label for="from">{{ __('admin.finance.from') }}</label><input id="from" name="from" type="date" value="{{ $from }}"></div>
  <div><label for="to">{{ __('admin.finance.to') }}</label><input id="to" name="to" type="date" value="{{ $to }}"></div>
  <div><label for="kind">{{ __('admin.finance.kind') }}</label>
    <select id="kind" name="kind"><option value="">{{ __('admin.finance.all') }}</option>@foreach (['income', 'expense'] as $k)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ __('admin.finance.kind_'.$k) }}</option>@endforeach</select></div>
  <div><label for="status">{{ __('admin.finance.status') }}</label>
    <select id="status" name="status"><option value="">{{ __('admin.finance.all') }}</option>@foreach (['pending_approval', 'posted', 'rejected'] as $st)<option value="{{ $st }}" @selected(request('status') === $st)>{{ __('admin.finance.status_'.$st) }}</option>@endforeach</select></div>
  <div><button type="submit">{{ __('admin.finance.show_range') }}</button></div>
</form>

<div class="card">
  <h2>{{ __('admin.finance.summary', ['from' => $from, 'to' => $to]) }}</h2>
  <table>
    <tbody>
      <tr><th>{{ __('admin.finance.total_income') }}</th><td>LKR {{ $M::format($summary['income']) }}</td></tr>
      <tr><th>{{ __('admin.finance.total_expense') }}</th><td>LKR {{ $M::format($summary['expense']) }}</td></tr>
      <tr><th>{{ __('admin.finance.net') }}</th><td><strong>LKR {{ $M::format($summary['net']) }}</strong></td></tr>
    </tbody>
  </table>
  @if ($summary['by_category'] !== [])
  <h3>{{ __('admin.finance.by_category') }}</h3>
  <ul>@foreach ($summary['by_category'] as $row)<li>{{ __('admin.finance.kind_'.$row['kind']) }} · {{ $categories[$row['category_id']]?->label() }}: LKR {{ $M::format($row['total']) }}</li>@endforeach</ul>
  @endif
  <p class="muted">{{ __('admin.finance.posted_only') }}</p>
  <p>
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare))<a href="{{ route('admin.finance.create') }}">{{ __('admin.finance.new_entry') }}</a> · @endif
    <a href="{{ route('admin.finance.export', ['from' => $from, 'to' => $to]) }}">{{ __('admin.finance.export_csv') }}</a> ·
    <a href="{{ route('admin.finance.categories') }}">{{ __('admin.finance.categories') }}</a>
    @if ($pending > 0) · <a href="{{ route('admin.finance.index', ['status' => 'pending_approval', 'from' => '2000-01-01', 'to' => $to]) }}">{{ __('admin.finance.pending_count', ['n' => $pending]) }}</a>@endif
  </p>
</div>

@if ($entries->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.finance.entry_no') }}</th><th>{{ __('admin.finance.date') }}</th><th>{{ __('admin.finance.kind') }}</th><th>{{ __('admin.finance.category') }}</th><th>{{ __('admin.finance.amount') }}</th><th>{{ __('admin.finance.description') }}</th><th>{{ __('admin.finance.status') }}</th></tr></thead>
  <tbody>
  @foreach ($entries as $e)
    <tr>
      <td><a href="{{ route('admin.finance.show', $e->id) }}"><code>{{ $e->entry_no }}</code></a></td>
      <td>{{ $e->occurred_on->format('Y-m-d') }}</td>
      <td>{{ __('admin.finance.kind_'.$e->kind) }}</td>
      <td>{{ $e->category?->label() }}</td>
      <td>{{ $M::format($e->amount) }}</td>
      <td>{{ \Illuminate\Support\Str::limit($e->description, 60) }}</td>
      <td>{{ __('admin.finance.status_'.$e->status) }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $entries])
@endif
@endsection
