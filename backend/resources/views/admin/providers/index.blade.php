@extends('layouts.admin')
@section('title', __('admin.nav.providers'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
<h1>{{ __('admin.nav.providers') }}</h1>
<p class="muted">{{ __('admin.providers.intro') }}</p>
<form method="get" action="{{ route('admin.providers.index') }}"><label for="q">{{ __('admin.categories.search') }}</label><input id="q" name="q" value="{{ $q }}" maxlength="60"> <button type="submit">{{ __('admin.categories.search') }}</button></form>
@if ($profiles->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.providers.name') }}</th><th>{{ __('admin.providers.services') }}</th><th>{{ __('admin.providers.districts') }}</th><th>{{ __('admin.providers.public') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($profiles as $p)
    @php($missing = \App\Domain\Providers\Services\ProviderProfileService::missing($p))
    <tr>
      <td>{{ $p->public_name }}@if ($p->bio)<br><span class="muted prewrap">{{ \Illuminate\Support\Str::limit($p->bio, 160) }}</span>@endif</td>
      <td>{{ $p->services->map(fn ($s) => $s->category->code)->implode(', ') }}</td>
      <td>{{ $p->areas->pluck('district')->implode(', ') }}</td>
      <td>{{ $missing === [] ? __('admin.providers.listed') : implode(', ', array_map(fn ($m) => __('admin.providers.missing_'.$m), $missing)) }}
        @if ($p->hidden_reason)<br><span class="muted">{{ $p->hidden_reason }}</span>@endif</td>
      <td>
        @if ($me->hasPermission($P::ModerationAct))
          <form method="post" action="{{ route('admin.providers.hide', $p->id) }}">@csrf
            @if ($p->hidden_at)
              <input type="hidden" name="hide" value="0"><button type="submit">{{ __('admin.providers.show') }}</button>
            @else
              <input type="hidden" name="hide" value="1"><label for="r-{{ $p->id }}">{{ __('admin.ads.stop_reason') }}</label><input id="r-{{ $p->id }}" name="reason" maxlength="300" required>
              <button type="submit">{{ __('admin.providers.hide') }}</button>
            @endif
          </form>
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $profiles])
@endif
@endsection
