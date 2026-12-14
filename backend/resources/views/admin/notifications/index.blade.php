@extends('layouts.admin')
@section('title', __('admin.notifications.title'))
@section('content')
<h1>{{ __('admin.notifications.title') }}</h1>
@if (session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if (session('error'))<p class="error" role="alert">{{ session('error') }}</p>@endif
<div class="card" id="channel-status">
  <p>{{ __('admin.notifications.intro') }}</p>
  <table>
    <tr><th>SMS</th><td>{{ $values['notify.sms.enabled'] ? __('admin.config.yes') : __('admin.config.no') }}</td>
      <td>{{ $smsReady ? __('admin.notifications.provider_ready') : __('admin.notifications.provider_missing') }}</td>
      <td>{{ __('admin.notifications.today', ['n' => $smsToday, 'cap' => $values['notify.sms.daily_cap']]) }}</td>
      <td>{{ count($values['notify.sms.kinds']) }} {{ __('admin.notifications.kinds') }}</td></tr>
    <tr><th>Email</th><td>{{ $values['notify.email.enabled'] ? __('admin.config.yes') : __('admin.config.no') }}</td>
      <td>{{ $mailReady ? __('admin.notifications.provider_ready') : __('admin.notifications.provider_missing') }}</td><td></td>
      <td>{{ count($values['notify.email.kinds']) }} {{ __('admin.notifications.kinds') }}</td></tr>
  </table>
  <p class="muted">{{ __('admin.notifications.where_settings') }} <a href="{{ route('admin.settings.index') }}">{{ __('admin.nav.settings') }}</a></p>
  <p class="muted">{{ __('admin.notifications.secret_note') }}</p>
</div>
@if (auth('staff')->user()?->hasPermission(\App\Domain\Staff\Support\StaffPermission::ConfigApprove))
<div class="card" id="channel-test">
  <h2>{{ __('admin.notifications.test') }}</h2>
  <form method="post" action="{{ route('admin.notifications.test') }}">@csrf
    <label for="channel">{{ __('admin.notifications.channel') }}</label>
    <select id="channel" name="channel"><option value="sms">SMS</option><option value="email">Email</option></select>
    <label for="to">{{ __('admin.notifications.to') }}</label>
    <input id="to" name="to" maxlength="190" placeholder="+947XXXXXXXX / name@example.com" required>
    @error('to')<p class="error" role="alert">{{ $message }}</p>@enderror
    <button class="btn" type="submit">{{ __('admin.notifications.send_test') }}</button>
  </form>
</div>
@endif
<div class="card">
  <h2>{{ __('admin.notifications.recent') }}</h2>
  <table id="recent-deliveries">
    <thead><tr><th>{{ __('admin.notifications.when') }}</th><th>{{ __('admin.notifications.channel') }}</th><th>{{ __('admin.notifications.kind') }}</th><th>{{ __('admin.notifications.result') }}</th></tr></thead>
    <tbody>
    @forelse ($recent as $r)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->setTimezone('Asia/Colombo')->format('Y-m-d H:i') }}</td><td>{{ strtoupper($r->channel) }}</td>
        <td>{{ __('admin.notify.kinds.'.$r->kind) }}</td><td>{{ __('admin.notifications.status_'.$r->status) }}@if ($r->reason) · {{ __('admin.notifications.reason_'.$r->reason) }}@endif</td></tr>
    @empty
      <tr><td colspan="4">{{ __('admin.notifications.none') }}</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@endsection
