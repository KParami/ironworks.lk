@extends('layouts.admin')
@section('title', __('admin.nav.verification'))
@section('content')
@php($mine = $case->assigned_staff_id === $me->id)
<div class="card">
  <h1>{{ $case->actor?->organization?->displayName() ?? $case->actor?->user?->profile?->display_name ?? '—' }} · {{ __('admin.roles_market.'.$case->role) }}</h1>
  <dl>
    <dt>{{ __('admin.verification.status') }}</dt><dd>{{ __('admin.verification.status_'.$case->status) }}</dd>
    <dt>{{ __('admin.verification.profile_type') }}</dt><dd>{{ __('admin.verification.type_'.($case->actor?->owner_type?->value ?? 'individual')) }} · <code>{{ $case->actor_id }}</code></dd>
    <dt>{{ __('admin.verification.submitted') }}</dt><dd>{{ $case->submitted_at?->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') ?? '—' }}</dd>
    <dt>{{ __('admin.verification.reviewer') }}</dt><dd>{{ $case->assignee?->name ?? '—' }}</dd>
    @if ($case->expires_at)<dt>{{ __('admin.verification.valid_until') }}</dt><dd>{{ $case->expires_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d') }}</dd>@endif
  </dl>
  <h2>{{ __('admin.verification.applicant_note') }}</h2>
  <p class="prewrap">{{ $case->applicant_note ?? '—' }}</p>

  <h2>{{ __('admin.verification.documents') }}</h2>
  <p class="muted">{{ __('admin.verification.viewer_hint') }}</p>
  <ul>
  @foreach ($case->documents as $d)
    <li>{{ __('admin.verification.kind_'.$d->kind) }} ·
      @if ($d->file?->state !== 'clean')
        <span class="pill">{{ __('admin.verification.not_scanned') }}</span>
      @elseif ($mine && $case->status === 'under_review')
        <a href="{{ route('admin.verification.document', [$case->id, $d->id]) }}" target="_blank" rel="noopener noreferrer">{{ __('admin.verification.view_document') }}</a>
      @else
        <span class="muted">{{ __('admin.verification.take_to_view') }}</span>
      @endif
    </li>
  @endforeach
  </ul>

  @if ($case->status === 'submitted')
    <form method="post" action="{{ route('admin.verification.take', $case->id) }}">@csrf
      <button class="primary" type="submit">{{ __('admin.verification.take') }}</button></form>
  @elseif ($case->status === 'under_review' && $mine)
    <form method="post" action="{{ route('admin.verification.decide', $case->id) }}">@csrf
      <fieldset><legend>{{ __('admin.verification.scope') }}</legend>
        @foreach (\App\Domain\Verification\Models\VerificationCase::SCOPES as $s)
          <label class="inline-check"><input type="checkbox" name="scope[]" value="{{ $s }}" @checked(in_array($s, old('scope', []), true))> {{ __('admin.verification.scope_'.$s) }}</label>
        @endforeach
      </fieldset>
      <label for="message">{{ __('admin.verification.message') }}</label>
      <textarea id="message" name="message" rows="3" maxlength="1000">{{ old('message') }}</textarea>
      <label for="staff_note">{{ __('admin.verification.staff_note') }}</label>
      <textarea id="staff_note" name="staff_note" rows="2" maxlength="1000">{{ old('staff_note') }}</textarea>
      @foreach (['scope', 'message', 'staff_note'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
      <button class="primary" type="submit" name="decision" value="approve">{{ __('admin.verification.approve') }}</button>
      <button type="submit" name="decision" value="more_info">{{ __('admin.verification.ask_more') }}</button>
      <button type="submit" name="decision" value="reject">{{ __('admin.verification.reject') }}</button>
    </form>
  @elseif ($case->status === 'approved')
    <p>{{ __('admin.verification.scope') }}: @foreach ($case->scope ?? [] as $s){{ __('admin.verification.scope_'.$s) }}@if (! $loop->last), @endif @endforeach</p>
    <form method="post" action="{{ route('admin.verification.suspend', $case->id) }}">@csrf
      <label for="reason">{{ __('admin.verification.suspend_reason') }}</label>
      <textarea id="reason" name="reason" rows="2" minlength="10" maxlength="1000" required></textarea>
      @error('reason')<p class="error">{{ $message }}</p>@enderror
      <button type="submit">{{ __('admin.verification.suspend') }}</button>
    </form>
  @endif
  @if ($case->message_to_applicant)
    <h2>{{ __('admin.verification.message') }}</h2><p class="prewrap">{{ $case->message_to_applicant }}</p>
  @endif
  @if ($case->staff_note)
    <h2>{{ __('admin.verification.staff_note') }}</h2><p class="prewrap">{{ $case->staff_note }}</p>
  @endif
</div>
@endsection
