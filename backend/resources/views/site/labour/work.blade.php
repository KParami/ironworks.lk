@extends('site.layout')
@section('title', __('site.lab_work'))
@section('noindex', '1')
@section('content')
@php($M = \App\Support\Money::class)
<p><a href="{{ route('site.labour.show', $r['id']) }}">← {{ $r['title'] }}</a></p>
<div class="card">
  <h1>{{ __('site.lab_work') }}</h1>
  <p class="muted">{{ $r['number'] }} · {{ $r['start_date'] }} → {{ $r['end_date'] }}@if ($offer) · {{ $offer['provider']['name'] }}@endif</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <p>{{ __('site.lab_review_help') }}</p>
</div>

@foreach ($assignments as $a)
  <article class="card">
    <h2>{{ $a['worker'] }} — {{ $a['skill_title'] }}</h2>
    <p class="muted">LKR {{ $M::format($a['day_rate']) }} {{ __('site.lab_per_day_short') }}@if ($a['overtime_rate']) · {{ __('site.lab_ot_rate', ['amount' => $M::format($a['overtime_rate'])]) }}@endif</p>
    @if ($a['attendance'] === [])<p>{{ __('site.lab_no_days') }}</p>@endif
    @foreach ($a['attendance'] as $d)
      <div class="day" id="day-{{ $d['id'] }}">
        <p><strong>{{ $d['work_date'] }}</strong> · {{ __('site.lab_att_'.$d['status']) }}
          @if ($d['check_in']) · {{ $d['check_in'] }}–{{ $d['check_out'] }}@endif
          @if ((float) $d['overtime_hours'] > 0) · {{ __('site.lab_ot', ['hours' => rtrim(rtrim($d['overtime_hours'], '0'), '.')]) }}@if ($d['overtime_approved']) ✓@endif @endif
          · <em>{{ __('site.lab_review_'.$d['review']) }}</em>@if ($d['revision'] > 1) · {{ __('site.lab_revision', ['n' => $d['revision']]) }}@endif</p>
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
  </article>
@endforeach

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
  <p><strong>{{ __('site.lab_sheet_total') }}: LKR {{ $M::format($sheet['total']) }}</strong></p>
  <p class="muted">{{ __('site.lab_pay_note') }}</p>
</div>
@endsection
