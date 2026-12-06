@extends('layouts.admin')
@section('title', $ticket->reference)
@section('main_class', 'wide')
@section('content')
@php($mine = $ticket->assigned_staff_id === $me->id)
<div class="card">
  <h1><code>{{ $ticket->reference }}</code> · {{ $ticket->subject }}</h1>
  <dl>
    <dt>{{ __('admin.support.requester') }}</dt><dd>{{ $ticket->user?->profile?->display_name ?? '—' }} · {{ $ticket->user?->maskedPhone() }} · {{ __('admin.support.mode_'.$ticket->mode) }}</dd>
    <dt>{{ __('admin.support.type') }}</dt><dd>{{ __('admin.support.type_'.$ticket->type) }}@if ($ticket->related_reference) · <code>{{ $ticket->related_reference }}</code>@endif</dd>
    <dt>{{ __('admin.support.status') }}</dt><dd>{{ __('admin.support.status_'.$ticket->status) }}@if ($ticket->escalated) <span class="pill">{{ __('admin.support.escalated_pill') }}</span>@endif @if ($ticket->reopen_count > 0) · {{ __('admin.support.reopened_times', ['n' => $ticket->reopen_count]) }}@endif</dd>
    <dt>{{ __('admin.support.first_response_due') }}</dt><dd>{{ $ticket->first_response_due_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}@if ($ticket->firstResponseLate()) <span class="pill">{{ __('admin.support.late') }}</span>@endif</dd>
    <dt>{{ __('admin.support.resolution_due') }}</dt><dd>{{ $ticket->resolution_due_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}@if ($ticket->resolutionLate()) <span class="pill">{{ __('admin.support.late') }}</span>@endif</dd>
    <dt>{{ __('admin.support.assignee') }}</dt><dd>{{ $ticket->assignee?->name ?? '—' }}</dd>
    @if ($ticket->csat_score)<dt>{{ __('admin.support.rating') }}</dt><dd>{{ $ticket->csat_score }}/5 @if ($ticket->csat_comment)· <span class="prewrap">{{ $ticket->csat_comment }}</span>@endif</dd>@endif
  </dl>

  @if ($ticket->status !== 'closed')
    <div class="row">
      @if (! $mine)
        <form method="post" action="{{ route('admin.support.take', $ticket->id) }}">@csrf<button class="primary" type="submit">{{ __('admin.support.take') }}</button></form>
      @endif
      <form method="post" action="{{ route('admin.support.assign', $ticket->id) }}">@csrf
        <label for="staff_id">{{ __('admin.support.assign_to') }}</label>
        <select id="staff_id" name="staff_id">@foreach ($staff as $s)<option value="{{ $s->id }}" @selected($s->id === $ticket->assigned_staff_id)>{{ $s->name }}</option>@endforeach</select>
        <button type="submit">{{ __('admin.support.assign') }}</button></form>
      <form method="post" action="{{ route('admin.support.priority', $ticket->id) }}">@csrf
        <label for="priority">{{ __('admin.support.priority') }}</label>
        <select id="priority" name="priority">@foreach (\App\Domain\Support\Models\SupportTicket::PRIORITIES as $p)<option value="{{ $p }}" @selected($p === $ticket->priority)>{{ __('admin.support.priority_'.$p) }}</option>@endforeach</select>
        <button type="submit">{{ __('admin.support.save') }}</button></form>
    </div>
  @endif
</div>

<h2>{{ __('admin.support.conversation') }}</h2>
@foreach ($ticket->messages as $m)
  <div class="card @if ($m->internal) muted @endif">
    <p><strong>
      @if ($m->author_type === 'user'){{ __('admin.support.from_user') }}@elseif ($m->author_type === 'staff'){{ $m->staffAuthor?->name }}@else{{ __('admin.support.from_system') }}@endif
    </strong> · {{ $m->created_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}
    @if ($m->internal) <span class="pill">{{ __('admin.support.internal_note') }}</span>@endif</p>
    {{-- User text: escaped, never interpreted. --}}
    <p class="prewrap">{{ $m->body }}</p>
    @foreach ($m->attachments as $a)
      <p>📎
        @if ($a->file?->state !== 'clean'){{ __('admin.support.attachment_not_scanned') }}
        @elseif ($mine)<a href="{{ route('admin.support.attachment', [$ticket->id, $a->id]) }}" target="_blank" rel="noopener noreferrer">{{ __('admin.support.view_attachment') }}</a>
        @else<span class="muted">{{ __('admin.support.take_to_view') }}</span>@endif
      </p>
    @endforeach
  </div>
@endforeach

@if ($ticket->status !== 'closed' && $mine)
  <div class="card">
    <form method="post" action="{{ route('admin.support.reply', $ticket->id) }}">@csrf
      <label for="body">{{ __('admin.support.your_message') }}</label>
      <textarea id="body" name="body" rows="5" maxlength="5000" required>{{ old('body') }}</textarea>
      @error('body')<p class="error">{{ $message }}</p>@enderror
      <button class="primary" type="submit" name="action" value="reply">{{ __('admin.support.send_reply') }}</button>
      <button type="submit" name="action" value="resolve">{{ __('admin.support.send_resolve') }}</button>
      <button type="submit" name="action" value="note">{{ __('admin.support.add_note') }}</button>
    </form>
  </div>
  @if (! $ticket->escalated && in_array($ticket->status, ['open', 'pending_user'], true))
    <div class="card">
      <form method="post" action="{{ route('admin.support.escalate', $ticket->id) }}">@csrf
        <label for="reason">{{ __('admin.support.escalate_reason') }}</label>
        <textarea id="reason" name="reason" rows="2" minlength="10" maxlength="1000" required></textarea>
        @error('reason')<p class="error">{{ $message }}</p>@enderror
        <button type="submit">{{ __('admin.support.escalate') }}</button>
      </form>
    </div>
  @endif
@endif
@endsection
