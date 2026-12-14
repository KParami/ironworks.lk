@extends('site.layout')
@section('title', __('site.ss_title'))
@section('noindex', '1')
@section('content')
<div class="narrow">
  <h1>{{ __('site.ss_title') }}</h1>
  <p>{{ __('site.ss_intro') }}</p>
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  @if (! $userActive)<p class="error">{{ __('site.pt_suspended') }}</p>@endif
  @forelse ($profiles as $p)
    <div class="card pt-profile" id="start-{{ $p['id'] }}">
      <h2>{{ $p['name'] }} <span class="pill">{{ $p['business'] ? __('site.pt_business') : __('site.pt_personal') }}</span></h2>
      @if ($p['suspended'])<p class="error">{{ __('site.pt_suspended') }}</p>@endif
      @if ($p['roles'] === [])
        <p class="muted" id="start-none-{{ $p['id'] }}">{{ __('site.ss_none_open') }}</p>
      @endif
      <ul class="ss-roles">
        @foreach ($p['roles'] as $r)
          <li id="role-{{ $p['id'] }}-{{ $r['role'] }}">
            <span><strong>{{ __('site.pt_role_'.$r['role']) }}</strong><br><span class="muted">{{ __('site.ss_help_'.$r['role']) }}</span></span>
            @if (in_array($r['status'], ['active', 'pending_verification'], true))
              <span class="pill {{ $r['status'] === 'active' ? 'ok' : '' }}">{{ __('site.pt_status_'.$r['status']) }}</span>
            @elseif ($r['status'] === 'suspended')
              <span class="pill">{{ __('site.ss_role_suspended') }}</span>
            @elseif ($userActive && ! $p['suspended'])
              <form method="post" action="{{ route('site.portal.start.add') }}">@csrf
                <input type="hidden" name="actor_id" value="{{ $p['id'] }}"><input type="hidden" name="role" value="{{ $r['role'] }}">
                <button class="btn" type="submit">{{ __('site.ss_add') }}</button>
              </form>
            @endif
          </li>
        @endforeach
      </ul>
    </div>
  @empty
    <div class="card"><p>{{ __('site.ss_no_profiles') }}</p></div>
  @endforelse
  <p class="muted" id="ss-verify">{{ __('site.ss_verify_note') }}</p>
</div>
@endsection
