@extends('layouts.admin')
@section('title', __('admin.nav.privacy_requests'))
@section('content')
<div class="card">
  <h1>{{ __('admin.privacy_requests.type_'.$req->type) }}</h1>
  <dl>
    <dt>{{ __('admin.privacy_requests.status') }}</dt><dd>{{ __('admin.privacy_requests.status_'.$req->status) }}</dd>
    <dt>{{ __('admin.privacy_requests.account') }}</dt><dd><code>{{ $req->user_id }}</code> · {{ $req->user?->maskedPhone() }}</dd>
    <dt>{{ __('admin.privacy_requests.received') }}</dt><dd>{{ $req->created_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }}</dd>
    <dt>{{ __('admin.privacy_requests.due') }}</dt><dd>{{ $req->due_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d') }}</dd>
    <dt>{{ __('admin.privacy_requests.assigned') }}</dt><dd>{{ $req->assignee?->name ?? '—' }}</dd>
  </dl>
  <h2>{{ __('admin.privacy_requests.details') }}</h2>
  {{-- User text: escaped, never interpreted (CLAUDE.md §5). --}}
  <p class="prewrap">{{ $req->details ?? '—' }}</p>
  <p class="muted">{{ __('admin.privacy_requests.identity_hint') }}</p>

  @if ($req->status === 'submitted')
    <form method="post" action="{{ route('admin.privacy.requests.take', $req->id) }}">@csrf
      <button class="primary" type="submit">{{ __('admin.privacy_requests.take') }}</button></form>
  @elseif ($req->status === 'in_progress' && $req->assigned_staff_id === $me->id)
    <form method="post" action="{{ route('admin.privacy.requests.close', $req->id) }}">@csrf
      <label for="note">{{ __('admin.privacy_requests.note') }}</label>
      <textarea id="note" name="note" rows="4" minlength="10" maxlength="2000" required>{{ old('note') }}</textarea>
      @error('note')<p class="error">{{ $message }}</p>@enderror
      <button class="primary" type="submit" name="outcome" value="completed">{{ __('admin.privacy_requests.complete') }}</button>
      <button type="submit" name="outcome" value="rejected">{{ __('admin.privacy_requests.reject') }}</button>
    </form>
  @elseif ($req->outcome_note !== null)
    <h2>{{ __('admin.privacy_requests.note') }}</h2><p class="prewrap">{{ $req->outcome_note }}</p>
  @endif
</div>
@endsection
