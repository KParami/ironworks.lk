@extends('site.layout')
@section('title', $v['title'])
@section('description', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($v['duties'] ?? ''))) ?: __('site.meta_description'), 155))
@section('content')
<p><a href="{{ route('site.jobs.index') }}">← {{ __('site.jb_nav') }}</a></p>
<div class="detail">
<div class="d-main">
<div class="card d-hero">
  {{-- IW-132: a clearly labelled sample picture until sellers can upload real photos (same as the result cards). --}}
  <div class="d-thumb d-photo" aria-hidden="true"><img src="/img/site/photos/{{ \App\Support\SiteIcons::sample('job', 0) }}.jpg" alt="" width="640" height="320"><span class="sample">{{ __('site.sample_pic') }}</span></div>
  <h1>{{ $v['title'] }}</h1>
  <p class="muted">{{ $v['number'] }} · {{ $v['employer']['name'] }}@if ($v['employer']['verification']) · <span class="sponsored">✓ {{ __('site.jb_verified') }}</span>@endif</p>
  <p><strong>{{ __('site.jb_no_fee') }}</strong></p>
  <ul>
    <li>{{ __('site.jb_pay') }}: <strong>@include('site.jobs._pay', ['v' => $v])</strong></li>
    <li>{{ __('site.district') }}: {{ $v['town'] }}, {{ $v['district']['name'] }}</li>
    <li>{{ __('site.jb_type') }}: {{ __('site.jb_t_'.$v['employment_type']) }} · {{ __('site.jb_shift') }}: {{ __('site.jb_s_'.$v['shift']) }} · {{ __('site.jb_work') }}: {{ __('site.jb_w_'.$v['work_type']) }}</li>
    <li>{{ __('site.jb_openings') }}: {{ $v['openings'] }}</li>
    @if ($v['skills'] !== [])<li>{{ __('site.jb_skill') }}: {{ collect($v['skills'])->pluck('title')->join(', ') }}</li>@endif
    <li>{{ __('site.jb_expires') }}: {{ \Illuminate\Support\Carbon::parse($v['expires_at'])->timezone('Asia/Colombo')->toDateString() }}</li>
  </ul>
  <h2>{{ __('site.jb_duties') }}</h2><p class="prewrap">{{ $v['duties'] }}</p>
  @if ($v['requirements'])<h2>{{ __('site.jb_requirements') }}</h2><p class="prewrap">{{ $v['requirements'] }}</p>@endif
  @if ($v['safety'])<h2>{{ __('site.jb_safety') }}</h2><p class="prewrap">{{ $v['safety'] }}</p>@endif
  @if ($v['benefits'])<h2>{{ __('site.jb_benefits') }}</h2><p class="prewrap">{{ $v['benefits'] }}</p>@endif
</div>
</div>
<aside class="d-side">
<div class="card" id="apply">
  <h2>{{ __('site.jb_apply') }}</h2>
  @if (! $signedIn)
    <p><a class="btn" href="{{ route('site.sign-in') }}">{{ __('site.jb_sign_in_to_apply') }}</a></p>
  @elseif ($profile === null)
    <p>{{ __('site.jb_need_profile') }} <a class="btn" href="{{ route('site.jobs.profile') }}">{{ __('site.jb_profile') }}</a></p>
  @else
    @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
    <form method="post" action="{{ route('site.jobs.apply', $v['id']) }}">@csrf
      <p>{{ __('site.jb_share_intro') }}</p>
      <p><strong>{{ __('site.jb_headline') }}:</strong> {{ $profile['headline'] }}</p>
      @foreach ($shareable as $f)
        <label><input type="checkbox" name="share[]" value="{{ $f }}" @checked(in_array($f, ['skills', 'experience_years'], true))> {{ __('site.jb_f_'.$f) }}</label>
      @endforeach
      <label for="note">{{ __('site.jb_note') }}</label><textarea id="note" name="note" rows="3" maxlength="2000">{{ old('note') }}</textarea>
      <button class="btn" type="submit">{{ __('site.jb_send') }}</button>
    </form>
  @endif
</div>
</aside>
</div>
@include('site.safety._menu', ['type' => 'job_vacancy', 'id' => $v['id'], 'ownerId' => $v['employer']['actor_id'], 'ownerName' => $v['employer']['name']])
@endsection
