@extends('layouts.admin')
@section('title', $entry->entry_no)
@section('content')
@php($M = \App\Support\Money::class)
<div class="card">
  <h1><code>{{ $entry->entry_no }}</code> · {{ __('admin.finance.kind_'.$entry->kind) }}</h1>
  <dl>
    <dt>{{ __('admin.finance.status') }}</dt><dd>{{ __('admin.finance.status_'.$entry->status) }}</dd>
    <dt>{{ __('admin.finance.amount') }}</dt><dd>LKR {{ $M::format($entry->amount) }}</dd>
    <dt>{{ __('admin.finance.date') }}</dt><dd>{{ $entry->occurred_on->format('Y-m-d') }}</dd>
    <dt>{{ __('admin.finance.category') }}</dt><dd>{{ $entry->category?->label() }}</dd>
    <dt>{{ __('admin.finance.description') }}</dt><dd class="prewrap">{{ $entry->description }}</dd>
    <dt>{{ __('admin.finance.counterparty') }}</dt><dd>{{ $entry->counterparty ?? '—' }}</dd>
    <dt>{{ __('admin.finance.reference') }}</dt><dd>{{ $entry->reference ?? '—' }}</dd>
    <dt>{{ __('admin.maker') }}</dt><dd>{{ $entry->maker?->name }} · {{ $entry->created_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}</dd>
    @if ($entry->decided_by_staff_id)<dt>{{ __('admin.finance.decided_by') }}</dt><dd>{{ $entry->decider?->name }} · {{ $entry->decided_at?->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}@if ($entry->decision_note) · <span class="prewrap">{{ $entry->decision_note }}</span>@endif</dd>@endif
    @if ($entry->original)<dt>{{ __('admin.finance.reverses') }}</dt><dd><a href="{{ route('admin.finance.show', $entry->original->id) }}"><code>{{ $entry->original->entry_no }}</code></a></dd>@endif
    @if ($entry->reversal)<dt>{{ __('admin.finance.reversed_by') }}</dt><dd><a href="{{ route('admin.finance.show', $entry->reversal->id) }}"><code>{{ $entry->reversal->entry_no }}</code></a> ({{ __('admin.finance.status_'.$entry->reversal->status) }})</dd>@endif
  </dl>
  <p class="muted">{{ __('admin.finance.immutable_hint') }}</p>

  @if ($entry->status === 'pending_approval' && $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove) && $entry->created_by_staff_id !== $me->id)
    <form method="post" action="{{ route('admin.finance.decide', $entry->id) }}">@csrf
      <label for="note">{{ __('admin.finance.decision_note') }}</label>
      <textarea id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
      @error('note')<p class="error">{{ $message }}</p>@enderror
      <button class="primary" type="submit" name="decision" value="approve">{{ __('admin.finance.approve') }}</button>
      <button type="submit" name="decision" value="reject">{{ __('admin.finance.reject') }}</button>
    </form>
  @elseif ($entry->status === 'pending_approval')
    <p>{{ __('admin.finance.waiting_second') }}</p>
  @endif

  @if ($entry->status === 'posted' && $entry->reversal_of === null && ! ($entry->reversal && $entry->reversal->status !== 'rejected') && $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare))
    <form method="post" action="{{ route('admin.finance.reverse', $entry->id) }}">@csrf
      <label for="reason">{{ __('admin.finance.reverse_reason') }}</label>
      <textarea id="reason" name="reason" rows="2" minlength="10" maxlength="300" required></textarea>
      @error('reason')<p class="error">{{ $message }}</p>@enderror
      <button type="submit">{{ __('admin.finance.reverse') }}</button>
    </form>
  @endif
</div>
@endsection
