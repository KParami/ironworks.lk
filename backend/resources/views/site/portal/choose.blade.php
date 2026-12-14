@extends('site.layout')
@section('title', __('site.pt_choose_title'))
@section('noindex', '1')
@section('content')
<div class="narrow">
  <h1>{{ __('site.pt_choose_title') }}</h1>
  @if ($profiles->isEmpty())
    <div class="card" id="portal-none">
      <h2>{{ __('site.pt_none_title') }}</h2>
      <p>{{ __('site.pt_none_body') }}</p>
      <p><a class="btn" href="{{ route('site.portal.start') }}" id="start-selling">{{ __('site.ss_title') }}</a> <a href="{{ route('site.help') }}">{{ __('site.help') }}</a></p>
    </div>
  @else
    <p>{{ __('site.pt_choose_intro') }} <a href="{{ route('site.portal.start') }}" id="start-selling">{{ __('site.ss_add_more') }}</a></p>
    @foreach ($profiles as $p)
      <div class="card pt-profile" id="profile-{{ $p['id'] }}">
        <h2>{{ $p['name'] }} <span class="pill">{{ $p['business'] ? __('site.pt_business') : __('site.pt_personal') }}</span>
          @if ($p['current'])<span class="pill ok">{{ __('site.pt_current') }}</span>@endif</h2>
        <ul class="pt-roles">
          @foreach ($p['roles'] as $r)
            <li>{{ __('site.pt_role_'.$r['role']) }} — <span class="{{ $r['status'] === 'active' ? 'status' : 'muted' }}">{{ __('site.pt_status_'.$r['status']) }}</span></li>
          @endforeach
        </ul>
        @if ($p['suspended'])<p class="error">{{ __('site.pt_suspended') }}</p>@endif
        <form method="post" action="{{ route('site.portal.select') }}">@csrf
          <input type="hidden" name="actor_id" value="{{ $p['id'] }}">
          <button class="btn" type="submit">{{ __('site.pt_use') }}</button>
        </form>
      </div>
    @endforeach
  @endif
</div>
@endsection
