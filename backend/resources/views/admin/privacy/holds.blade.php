@extends('layouts.admin')
@section('title', __('admin.nav.holds'))
@section('main_class', 'wide')
@section('content')
<div class="card">
  <h1>{{ __('admin.nav.holds') }}</h1>
  <p class="muted">{{ __('admin.privacy.intro') }}</p>
  <form method="post" action="{{ route('admin.privacy.holds.store') }}">
    @csrf
    <div class="row">
      <div><label for="subject_type">{{ __('admin.privacy.subject_type') }}</label>
        <select id="subject_type" name="subject_type">@foreach (['user', 'organization', 'file'] as $t)<option value="{{ $t }}" @selected(old('subject_type') === $t)>{{ __('admin.privacy.type_'.$t) }}</option>@endforeach</select></div>
      <div><label for="subject_id">{{ __('admin.privacy.subject_id') }}</label><input id="subject_id" name="subject_id" maxlength="36" value="{{ old('subject_id') }}" required></div>
      <div><label for="review_by">{{ __('admin.privacy.review_by') }}</label><input id="review_by" name="review_by" type="date" value="{{ old('review_by') }}" required></div>
    </div>
    <label for="reason">{{ __('admin.reason') }}</label>
    <textarea id="reason" name="reason" rows="2" minlength="10" maxlength="1000" required>{{ old('reason') }}</textarea>
    @foreach (['subject_type', 'subject_id', 'review_by', 'reason'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
    <button class="primary" type="submit">{{ __('admin.privacy.place') }}</button>
  </form>
</div>

<h2>{{ __('admin.privacy.active') }}</h2>
@if ($active->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.privacy.subject_type') }}</th><th>{{ __('admin.privacy.subject_id') }}</th><th>{{ __('admin.reason') }}</th><th>{{ __('admin.privacy.review_by') }}</th><th>{{ __('admin.maker') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($active as $h)
    <tr>
      <td>{{ __('admin.privacy.type_'.$h->subject_type) }}</td><td><code>{{ $h->subject_id }}</code></td><td>{{ $h->reason }}</td>
      <td>{{ $h->review_by->format('Y-m-d') }}@if ($h->review_by->isPast()) <span class="pill">{{ __('admin.privacy.review_due') }}</span>@endif</td>
      <td>{{ $h->creator?->name }}</td>
      <td><form method="post" action="{{ route('admin.privacy.holds.release', $h->id) }}">@csrf
        <label for="note-{{ $h->id }}">{{ __('admin.privacy.release_note') }}</label><input id="note-{{ $h->id }}" name="note" minlength="5" maxlength="500" required>
        <button class="link" type="submit">{{ __('admin.privacy.release') }}</button></form></td>
    </tr>
  @endforeach
  </tbody>
</table>
@endif
@if ($released->isNotEmpty())
<h2>{{ __('admin.privacy.recently_released') }}</h2>
<ul>@foreach ($released as $h)<li>{{ __('admin.privacy.type_'.$h->subject_type) }} <code>{{ $h->subject_id }}</code> · {{ $h->released_at->timezone(config('ironworks.display_timezone'))->format('Y-m-d H:i') }} · {{ $h->release_note }}</li>@endforeach</ul>
@endif
@endsection
