@extends('site.layout')
@section('title', __('site.lab_work').' — '.$r['title'])
@section('noindex', '1')
@section('content')
@include('site.business.lb._nav')
@php($lkr = fn ($v) => $v === null ? '—' : 'LKR '.\App\Support\Money::format($v))
@php($t = fn ($v) => \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Colombo')->format('Y-m-d H:i'))
<div class="card">
  <p class="muted">{{ $r['number'] }} · {{ __('site.bz_customer') }}</p>
  <h1>{{ __('site.lab_work') }}: {{ $r['title'] }}</h1>
  <p>{{ $r['district']['name'] }}@if ($r['area']), {{ $r['area'] }}@endif · {{ $r['start_date'] }} → {{ $r['end_date'] }}@if ($r['hours']) · {{ $r['hours'] }}@endif</p>
  <p class="muted">{{ __('site.lw_web_no_location') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
</div>

@foreach ($assignments as $a)
<div class="card" id="asg-{{ $a['id'] }}">
  <h2>{{ $a['worker'] }} · {{ $a['skill_title'] }} @if ($a['released'])<span class="pill">{{ __('site.lab_released') }}</span>@endif</h2>
  <p class="muted">{{ $a['start_date'] }} → {{ $a['end_date'] }} · {{ $lkr($a['day_rate']) }} {{ __('site.per_day') }}@if ($a['overtime_rate']) · {{ __('site.lab_ot_rate') }} {{ $lkr($a['overtime_rate']) }}@endif</p>
  @if ($a['attendance'] !== [])
  <table class="bz-table"><thead><tr><th>{{ __('site.hw_when') }}</th><th>{{ __('site.lw_status') }}</th><th>{{ __('site.lab_ot_hours') }}</th><th>{{ __('site.lw_customer_review') }}</th></tr></thead><tbody>
    @foreach ($a['attendance'] as $d)
      <tr><td>{{ $d['work_date'] }}@if ($d['check_in']) · {{ $d['check_in'] }}–{{ $d['check_out'] }}@endif</td>
        <td>{{ __('site.lab_att_'.$d['status']) }}@if ($d['site_code_verified']) · {{ __('site.lab_code_verified') }}@endif @if ($d['recorded_offline']) · {{ __('site.lab_entered_offline', ['time' => $d['device_recorded_at'] ? $t($d['device_recorded_at']) : '']) }}@endif @if ($d['note'])<br><span class="muted">{{ $d['note'] }}</span>@endif</td>
        <td>{{ $d['overtime_hours'] }}</td>
        <td>{{ __('site.lw_review_'.$d['review']) }}@if ($d['customer_note'])<br><span class="muted">{{ $d['customer_note'] }}</span>@endif</td></tr>
    @endforeach
  </tbody></table>
  @endif
  @if (! $a['released'])
  <details @if ($loop->first) open @endif><summary>{{ __('site.lw_record_day') }}</summary>
    <form method="post" action="{{ route('site.biz.lb.day', $a['id']) }}" class="bz-3">@csrf
      <div><label for="wd-{{ $a['id'] }}">{{ __('site.lw_date') }}</label><input id="wd-{{ $a['id'] }}" type="date" name="work_date" required value="{{ min(max($today, $a['start_date']), $a['end_date']) }}"></div>
      <div><label for="st-{{ $a['id'] }}">{{ __('site.lw_status') }}</label><select id="st-{{ $a['id'] }}" name="status">@foreach (['present', 'late', 'left_early', 'half_day', 'absent'] as $s)<option value="{{ $s }}">{{ __('site.lab_att_'.$s) }}</option>@endforeach</select></div>
      <div><label for="ci-{{ $a['id'] }}">{{ __('site.lw_in') }}</label><input id="ci-{{ $a['id'] }}" type="time" name="check_in"></div>
      <div><label for="co-{{ $a['id'] }}">{{ __('site.lw_out') }}</label><input id="co-{{ $a['id'] }}" type="time" name="check_out"></div>
      <div><label for="ot-{{ $a['id'] }}">{{ __('site.lab_ot_hours') }}</label><input id="ot-{{ $a['id'] }}" name="overtime_hours" inputmode="decimal" placeholder="0"></div>
      <div><label for="sc-{{ $a['id'] }}">{{ __('site.lw_site_code') }}</label><input id="sc-{{ $a['id'] }}" name="site_code" inputmode="numeric" maxlength="6" pattern="\d{6}"></div>
      <div><label for="nt-{{ $a['id'] }}">{{ __('site.bz_note') }}</label><input id="nt-{{ $a['id'] }}" name="note" maxlength="300"></div>
      <div><button class="btn secondary" type="submit">{{ __('site.save') }}</button></div>
    </form>
  </details>
  <details><summary>{{ __('site.lw_change_title') }}</summary>
    <form method="post" action="{{ route('site.biz.lb.change', $a['id']) }}" class="bz-3">@csrf
      <input type="hidden" name="kind" value="extension">
      <div><label for="ne-{{ $a['id'] }}">{{ __('site.lab_new_end') }}</label><input id="ne-{{ $a['id'] }}" type="date" name="new_end_date" required></div>
      <div><label for="er-{{ $a['id'] }}">{{ __('site.hw_reason') }}</label><input id="er-{{ $a['id'] }}" name="reason" required minlength="3" maxlength="500"></div>
      <div><button class="btn secondary" type="submit">{{ __('site.lab_extend') }}</button></div>
    </form>
    @php($same = collect($workers)->filter(fn ($w) => collect($w['skills'])->pluck('code')->contains($a['skill']) && $w['name'] !== $a['worker']))
    @if ($same->isNotEmpty())
    <form method="post" action="{{ route('site.biz.lb.change', $a['id']) }}" class="bz-3">@csrf
      <input type="hidden" name="kind" value="replacement">
      <div><label for="nw-{{ $a['id'] }}">{{ __('site.lw_new_worker') }}</label><select id="nw-{{ $a['id'] }}" name="new_worker_id">@foreach ($same as $w)<option value="{{ $w['id'] }}">{{ $w['name'] }}</option>@endforeach</select></div>
      <div><label for="fd-{{ $a['id'] }}">{{ __('site.lw_from') }}</label><input id="fd-{{ $a['id'] }}" type="date" name="from_date" required></div>
      <div><label for="rr-{{ $a['id'] }}">{{ __('site.hw_reason') }}</label><input id="rr-{{ $a['id'] }}" name="reason" required minlength="3" maxlength="500"></div>
      <div><button class="btn secondary" type="submit">{{ __('site.lw_replace') }}</button></div>
    </form>
    @endif
  </details>
  @endif
</div>
@endforeach

@if ($changes !== [])
<div class="card" id="changes"><h2>{{ __('site.lab_changes') }}</h2>
  @foreach ($changes as $c)
    <div class="bz-issue"><p><strong>{{ __('site.lab_ch_'.$c['kind']) }}</strong> · <span class="pill">{{ __('site.lab_chs_'.$c['status']) }}</span>
      @if ($c['new_worker']) · {{ $c['new_worker'] }}@endif @if ($c['from_date']) · {{ __('site.lw_from') }} {{ $c['from_date'] }}@endif @if ($c['new_end_date']) · {{ __('site.lab_new_end') }} {{ $c['new_end_date'] }}@endif
      <br>{{ $c['reason'] }}@if ($c['decision_note'])<br><span class="muted">{{ $c['decision_note'] }}</span>@endif</p>
      @if ($c['status'] === 'pending')
        @if ($c['proposed_by'] === 'provider')
          <form method="post" action="{{ route('site.biz.lb.decide', [$c['id'], 'cancel']) }}">@csrf <button class="link" type="submit">{{ __('site.lab_withdraw') }}</button></form>
        @else
          <form method="post" action="{{ route('site.biz.lb.decide', [$c['id'], 'approve']) }}" class="bz-actions">@csrf
            <input name="note" maxlength="300" placeholder="{{ __('site.bz_note') }}" aria-label="{{ __('site.bz_note') }}">
            <button class="btn" type="submit">{{ __('site.lab_approve') }}</button>
            <button class="btn secondary" type="submit" formaction="{{ route('site.biz.lb.decide', [$c['id'], 'decline']) }}">{{ __('site.lab_decline') }}</button>
          </form>
        @endif
      @endif
    </div>
  @endforeach
</div>
@endif

<div class="card" id="timesheet"><h2>{{ __('site.lab_timesheet') }}</h2>
  <p class="muted">{{ __('site.lw_timesheet_help') }}</p>
  <table class="bz-table"><thead><tr><th>{{ __('site.lab_worker') }}</th><th>{{ __('site.lab_days') }}</th><th>{{ __('site.lab_ot_hours') }}</th><th>{{ __('site.lab_open_days') }}</th><th>LKR</th></tr></thead><tbody>
    @foreach ($timesheet['rows'] as $row)<tr><td>{{ $row['worker'] }}</td><td>{{ $row['days'] }}</td><td>{{ $row['overtime_hours'] }}</td><td>{{ $row['pending_days'] }}</td><td>{{ \App\Support\Money::format($row['amount']) }}</td></tr>@endforeach
  </tbody></table>
  <p><strong>{{ __('site.lab_sheet_total') }}: {{ $lkr($timesheet['total']) }}</strong></p>
</div>

<div class="card" id="incidents"><h2>{{ __('site.lab_incidents') }}</h2>
  @foreach ($incidents as $i)<p><strong>{{ __('site.lab_inc_'.$i['kind']) }}</strong> · {{ $i['occurred_on'] }} · {{ $i['description'] }}@if ($i['action_taken'])<br><span class="muted">{{ $i['action_taken'] }}</span>@endif</p>@endforeach
  <details><summary>{{ __('site.lab_incident_report') }}</summary>
    <p class="notice">{{ __('site.lab_incident_emergency') }}</p>
    <form method="post" action="{{ route('site.biz.lb.incident', $r['id']) }}">@csrf
      <div class="bz-3">
        <div><label for="ik">{{ __('site.lab_incident_kind') }}</label><select id="ik" name="kind">@foreach (['injury', 'near_miss', 'unsafe_condition', 'property_damage', 'other'] as $k)<option value="{{ $k }}">{{ __('site.lab_inc_'.$k) }}</option>@endforeach</select></div>
        <div><label for="io">{{ __('site.lab_incident_date') }}</label><input id="io" type="date" name="occurred_on" required value="{{ $today }}"></div>
      </div>
      <label for="idesc">{{ __('site.lab_incident_what') }}</label><textarea id="idesc" name="description" rows="3" required minlength="10" maxlength="3000"></textarea>
      <label for="iact">{{ __('site.lab_incident_action') }}</label><textarea id="iact" name="action_taken" rows="2" maxlength="1000"></textarea>
      <button class="btn secondary" type="submit">{{ __('site.lab_incident_send') }}</button>
    </form>
  </details>
</div>

<div class="card" id="labour-messages"><h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.bz_messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : __('site.bz_customer') }}</strong> · {{ $t($m['created_at']) }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  <form method="post" action="{{ route('site.biz.lb.message', $offer['id']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@endsection
