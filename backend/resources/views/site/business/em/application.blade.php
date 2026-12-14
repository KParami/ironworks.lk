@extends('site.layout')
@section('title', $a['number'])
@section('noindex', '1')
@section('content')
@include('site.business.em._nav')
@php($t = fn ($v) => \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Colombo')->format('Y-m-d H:i'))
<p><a href="{{ route('site.biz.em.vacancy', $a['vacancy']['id']) }}">← {{ $a['vacancy']['title'] }}</a></p>
<div class="card">
  <p class="muted">{{ $a['number'] }}</p>
  <h1>{{ $a['applicant'] }} <span class="pill">{{ __('site.jb_st_'.$a['status']) }}</span></h1>
  <p class="muted">{{ __('site.emw_shared_only') }}</p>
  @php($s = $a['shared'])
  <p><strong>{{ $s['headline'] ?? '' }}</strong></p>
  <ul>
    @if (isset($s['skills']))<li>{{ __('site.jb_f_skills') }}: {{ collect($s['skills'])->pluck('title')->implode(', ') }}</li>@endif
    @if (isset($s['experience_years']))<li>{{ __('site.jb_f_experience_years') }}: {{ $s['experience_years'] }}</li>@endif
    @if (isset($s['qualifications']))<li>{{ __('site.jb_f_qualifications') }}: {{ $s['qualifications'] }}</li>@endif
    @if (isset($s['languages']))<li>{{ __('site.jb_f_languages') }}: {{ is_array($s['languages']) ? implode(', ', $s['languages']) : $s['languages'] }}</li>@endif
    @if (isset($s['available_from']))<li>{{ __('site.jb_f_available_from') }}: {{ $s['available_from'] }}</li>@endif
  </ul>
  @if (isset($s['about']))<p class="prewrap">{{ $s['about'] }}</p>@endif
  @if ($a['note'])<p class="prewrap">{{ __('site.jb_note') }}: {{ $a['note'] }}</p>@endif
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if (! in_array($a['status'], ['accepted', 'rejected', 'withdrawn'], true))
  <form method="post" action="{{ route('site.biz.em.application.move', [$a['id'], 'shortlist']) }}" id="moves">@csrf
    <label for="note">{{ __('site.emw_move_note') }}</label><textarea id="note" name="note" rows="2" maxlength="1000"></textarea>
    <div class="bz-actions">
      @if (in_array($a['status'], ['submitted', 'viewed'], true))<button class="btn secondary" type="submit">{{ __('site.emw_shortlist') }}</button>@endif
      @if (in_array($a['status'], ['viewed', 'shortlisted'], true))<button class="btn secondary" type="submit" formaction="{{ route('site.biz.em.application.move', [$a['id'], 'interview']) }}">{{ __('site.emw_interview') }}</button>@endif
      @if (in_array($a['status'], ['shortlisted', 'interview'], true))<button class="btn" type="submit" formaction="{{ route('site.biz.em.application.move', [$a['id'], 'offer']) }}">{{ __('site.emw_offer') }}</button>@endif
      <button class="link" type="submit" formaction="{{ route('site.biz.em.application.move', [$a['id'], 'reject']) }}">{{ __('site.emw_reject') }}</button>
    </div>
  </form>
  @endif
</div>
<div class="card"><h2>{{ __('site.jb_timeline') }}</h2>
  <ul>@foreach ($a['timeline'] as $e)<li>{{ $t($e['at']) }} · {{ __('site.jb_st_'.$e['status']) }}@if ($e['note']) — {{ $e['note'] }}@endif</li>@endforeach</ul>
</div>
<div class="card" id="application-messages"><h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.emw_messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $a['applicant'] }}</strong> · {{ $t($m['created_at']) }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  <form method="post" action="{{ route('site.biz.em.application.message', $a['id']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'job_application', 'id' => $a['id'], 'biz' => true])
@endsection
