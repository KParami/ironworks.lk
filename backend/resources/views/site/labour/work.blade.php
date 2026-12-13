@extends('site.layout')
@section('title', __('site.lab_work'))
@section('noindex', '1')
@section('content')
@php($M = \App\Support\Money::class)
<p><a href="{{ route('site.labour.show', $r['id']) }}">← {{ $r['title'] }}</a></p>
<div class="card">
  <h1>{{ __('site.lab_work') }}</h1>
  <p class="muted">{{ $r['number'] }} · {{ $r['start_date'] }} → {{ $r['end_date'] }}@if ($providers !== []) · {{ implode(', ', $providers) }}@endif</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if ($remaining > 0 && $r['status'] === 'open')<p id="still-needed">{{ trans_choice('site.lab_still_needed', $remaining, ['n' => $remaining]) }}</p>@endif
  <p>{{ __('site.lab_review_help') }}</p>
</div>

<div class="card" id="site-code">
  <h2>{{ __('site.lab_site_code') }}</h2>
  @if ($siteCode)
    <p class="code" id="site-code-value"><strong>{{ $siteCode['code'] }}</strong> · {{ $siteCode['work_date'] }}</p>
    <p>{{ __('site.lab_site_code_share') }}</p>
  @else
    <p class="muted">{{ __('site.lab_site_code_help') }}</p>
    <form method="post" action="{{ route('site.labour.site-code', $r['id']) }}">@csrf <button class="btn secondary" type="submit">{{ __('site.lab_site_code_make') }}</button></form>
  @endif
</div>

@foreach ($assignments as $a)
  <article class="card">
    <h2>{{ $a['worker'] }} — {{ $a['skill_title'] }}</h2>
    <p class="muted">{{ $a['start_date'] }} → {{ $a['end_date'] }}@if ($a['released']) · <strong>{{ __('site.lab_released') }}</strong>@endif · LKR {{ $M::format($a['day_rate']) }} {{ __('site.lab_per_day_short') }}@if ($a['overtime_rate']) · {{ __('site.lab_ot_rate', ['amount' => $M::format($a['overtime_rate'])]) }}@endif</p>
    @if ($a['attendance'] === [])<p>{{ __('site.lab_no_days') }}</p>@endif
    @foreach ($a['attendance'] as $d)
      <div class="day" id="day-{{ $d['id'] }}">
        <p><strong>{{ $d['work_date'] }}</strong> · {{ __('site.lab_att_'.$d['status']) }}
          @if ($d['check_in']) · {{ $d['check_in'] }}–{{ $d['check_out'] }}@endif
          @if ((float) $d['overtime_hours'] > 0) · {{ __('site.lab_ot', ['hours' => rtrim(rtrim($d['overtime_hours'], '0'), '.')]) }}@if ($d['overtime_approved']) ✓@endif @endif
          · <em>{{ __('site.lab_review_'.$d['review']) }}</em>@if ($d['site_code_verified'] ?? false) · {{ __('site.lab_code_verified') }}@endif
          @if ($d['recorded_offline']) · {{ __('site.lab_entered_offline', ['time' => \Illuminate\Support\Carbon::parse($d['device_recorded_at'])->setTimezone('Asia/Colombo')->format('Y-m-d H:i')]) }}@endif
          @if ($d['location']) · <span class="loc">{{ __('site.lab_location_at', ['lat' => $d['location']['lat'], 'lng' => $d['location']['lng'], 'm' => $d['location']['accuracy_m']]) }}</span>@elseif ($d['location_recorded']) · {{ __('site.lab_location_deleted') }}@endif @if ($d['revision'] > 1) · {{ __('site.lab_revision', ['n' => $d['revision']]) }}@endif</p>
        @if ($d['note'])<p class="muted prewrap">{{ $d['note'] }}</p>@endif
        @if ($d['customer_note'])<p class="muted prewrap">{{ __('site.you') }}: {{ $d['customer_note'] }}</p>@endif
        @if ($d['review'] === 'pending')
          <form method="post" action="{{ route('site.labour.review', [$d['id'], 'confirm']) }}" class="inline">@csrf
            @if ((float) $d['overtime_hours'] > 0)
              <label><input type="checkbox" name="approve_overtime" value="1"> {{ __('site.lab_approve_ot') }}</label>
            @endif
            <button class="btn" type="submit">{{ __('site.lab_confirm') }}</button>
          </form>
          <form method="post" action="{{ route('site.labour.review', [$d['id'], 'dispute']) }}" class="inline">@csrf
            <label for="n-{{ $d['id'] }}">{{ __('site.reason') }}</label><input id="n-{{ $d['id'] }}" name="note" maxlength="300" required>
            <button class="btn secondary" type="submit">{{ __('site.lab_dispute') }}</button>
          </form>
        @endif
      </div>
    @endforeach
    @if (! $a['released'] && $a['end_date'] >= $today)
      @php($from = $a['start_date'] > $today ? $a['start_date'] : $today)
      <details>
        <summary>{{ __('site.lab_extend') }}</summary>
        <form method="post" action="{{ route('site.labour.assignment', [$a['id'], 'extend']) }}">@csrf
          <label for="ext-{{ $a['id'] }}">{{ __('site.lab_new_end') }}</label>
          <input id="ext-{{ $a['id'] }}" type="date" name="new_end_date" min="{{ \Carbon\Carbon::parse($a['end_date'])->addDay()->toDateString() }}" required>
          <label for="extr-{{ $a['id'] }}">{{ __('site.reason') }}</label><input id="extr-{{ $a['id'] }}" name="reason" minlength="3" maxlength="500" required>
          <p class="muted">{{ __('site.lab_extend_help') }}</p>
          <button class="btn secondary" type="submit">{{ __('site.lab_propose') }}</button>
        </form>
      </details>
      <details>
        <summary>{{ __('site.lab_remove') }}</summary>
        <form method="post" action="{{ route('site.labour.assignment', [$a['id'], 'remove']) }}">@csrf
          <input type="hidden" name="from_date" value="{{ $from }}">
          <p>{{ __('site.lab_remove_help', ['date' => $from]) }}</p>
          <label for="rem-{{ $a['id'] }}">{{ __('site.reason') }}</label><input id="rem-{{ $a['id'] }}" name="reason" minlength="3" maxlength="500" required>
          <button class="btn secondary" type="submit">{{ __('site.lab_remove') }}</button>
        </form>
      </details>
    @endif
  </article>
@endforeach

@if ($changes !== [])
  <div class="card" id="changes">
    <h2>{{ __('site.lab_changes') }}</h2>
    @php($names = collect($assignments)->pluck('worker', 'id'))
    @foreach ($changes as $c)
      <div class="day" id="change-{{ $c['id'] }}">
        <p><strong>{{ __('site.lab_ch_'.$c['kind'], ['worker' => $names[$c['assignment_id']] ?? '', 'new' => $c['new_worker'] ?? '', 'date' => $c['kind'] === 'extension' ? $c['new_end_date'] : $c['from_date']]) }}</strong>
          · <em>{{ __('site.lab_chs_'.$c['status']) }}</em></p>
        <p class="muted prewrap">{{ $c['reason'] }}@if ($c['decision_note']) — {{ $c['decision_note'] }}@endif</p>
        @if ($c['status'] === 'pending')
          @if ($c['proposed_by'] === 'customer')
            <form method="post" action="{{ route('site.labour.change', [$c['id'], 'cancel']) }}" class="inline">@csrf <button class="link" type="submit">{{ __('site.lab_withdraw') }}</button></form>
          @else
            <form method="post" action="{{ route('site.labour.change', [$c['id'], 'approve']) }}" class="inline">@csrf <button class="btn" type="submit">{{ __('site.lab_approve') }}</button></form>
            <form method="post" action="{{ route('site.labour.change', [$c['id'], 'decline']) }}" class="inline">@csrf
              <label for="chn-{{ $c['id'] }}">{{ __('site.reason') }}</label><input id="chn-{{ $c['id'] }}" name="note" maxlength="300" required>
              <button class="btn secondary" type="submit">{{ __('site.lab_decline') }}</button>
            </form>
          @endif
        @endif
      </div>
    @endforeach
  </div>
@endif

<div class="card" id="incidents">
  <h2>{{ __('site.lab_incidents') }}</h2>
  @foreach ($incidents as $i)
    <div class="day" id="incident-{{ $i['id'] }}">
      <p><strong>{{ __('site.lab_inc_'.$i['kind']) }}</strong> · {{ $i['occurred_on'] }}</p>
      <p class="prewrap">{{ $i['description'] }}</p>
      @if ($i['action_taken'])<p class="muted prewrap">{{ $i['action_taken'] }}</p>@endif
    </div>
  @endforeach
  <details>
    <summary>{{ __('site.lab_incident_report') }}</summary>
    <p class="notice">{{ __('site.lab_incident_emergency') }}</p>
    <form method="post" action="{{ route('site.labour.incident', $r['id']) }}">@csrf
      <label for="inc-kind">{{ __('site.lab_incident_kind') }}</label>
      <select id="inc-kind" name="kind">@foreach (\App\Domain\Labour\Services\LabourChangeService::INCIDENT_KINDS as $k)<option value="{{ $k }}">{{ __('site.lab_inc_'.$k) }}</option>@endforeach</select>
      <label for="inc-date">{{ __('site.lab_incident_date') }}</label><input id="inc-date" type="date" name="occurred_on" max="{{ $today }}" value="{{ $today }}" required>
      <label for="inc-what">{{ __('site.lab_incident_what') }}</label><textarea id="inc-what" name="description" minlength="10" maxlength="3000" required></textarea>
      <label for="inc-action">{{ __('site.lab_incident_action') }}</label><textarea id="inc-action" name="action_taken" maxlength="1000"></textarea>
      <button class="btn" type="submit">{{ __('site.lab_incident_send') }}</button>
    </form>
  </details>
</div>

<div class="card" id="timesheet">
  <h2>{{ __('site.lab_timesheet') }}</h2>
  <p class="muted">{{ __('site.lab_timesheet_help') }}</p>
  <table>
    <thead><tr><th>{{ __('site.lab_worker') }}</th><th>{{ __('site.lab_days') }}</th><th>{{ __('site.lab_ot_hours') }}</th><th>{{ __('site.lab_open_days') }}</th><th>LKR</th></tr></thead>
    <tbody>
    @foreach ($sheet['rows'] as $row)
      <tr><td>{{ $row['worker'] }}</td><td>{{ $row['days'] }}</td><td>{{ $row['overtime_hours'] }}</td><td>{{ $row['pending_days'] }} / {{ $row['disputed_days'] }}</td><td>{{ $M::format($row['amount']) }}</td></tr>
    @endforeach
    </tbody>
  </table>
  @foreach (['weeks' => 'lab_by_week', 'months' => 'lab_by_month'] as $k => $label)
    @if ($sheet[$k] !== [])
      <h3>{{ __('site.'.$label) }}</h3>
      <table id="sheet-{{ $k }}">
        <thead><tr><th>{{ __('site.lab_period') }}</th><th>{{ __('site.lab_days') }}</th><th>{{ __('site.lab_ot_hours') }}</th><th>LKR</th></tr></thead>
        <tbody>
        @foreach ($sheet[$k] as $p)
          <tr><td>{{ $k === 'weeks' ? __('site.lab_week_of', ['date' => $p['period']]) : $p['period'] }}</td><td>{{ $p['days'] }}</td><td>{{ $p['overtime_hours'] }}</td><td>{{ $M::format($p['amount']) }}</td></tr>
        @endforeach
        </tbody>
      </table>
    @endif
  @endforeach
  <p><strong>{{ __('site.lab_sheet_total') }}: LKR {{ $M::format($sheet['total']) }}</strong></p>
  <p class="muted">{{ __('site.lab_pay_note') }}</p>
</div>
@endsection
