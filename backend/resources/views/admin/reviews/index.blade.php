@extends('layouts.admin')
@section('title', __('admin.nav.reviews'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
<h1>{{ __('admin.nav.reviews') }}</h1>
<p class="muted">{{ __('admin.reviews.intro') }}</p>
@if ($reviews->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
<table>
  <thead><tr><th>{{ __('admin.providers.name') }}</th><th>{{ __('admin.reviews.rating') }}</th><th>{{ __('admin.reviews.text') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($reviews as $r)
    <tr>
      <td>{{ $names[$r->provider_actor_id] ?? '—' }}<br><span class="muted">{{ $r->created_at->timezone('Asia/Colombo')->format('Y-m-d') }}</span></td>
      <td>{{ str_repeat('★', $r->rating) }}{{ str_repeat('☆', 5 - $r->rating) }}</td>
      <td class="prewrap">{{ $r->body }}@if ($r->reply)<br><em>{{ __('admin.reviews.reply') }}:</em> {{ $r->reply }}@endif
        @if ($r->hidden_reason)<br><span class="pill">{{ __('admin.requests.hidden_label') }}: {{ $r->hidden_reason }}</span>@endif</td>
      <td>
        @if ($me->hasPermission($P::ModerationAct))
          <form method="post" action="{{ route('admin.reviews.hide', $r->id) }}">@csrf
            @if ($r->hidden_at)
              <input type="hidden" name="hide" value="0"><button type="submit">{{ __('admin.providers.show') }}</button>
            @else
              <input type="hidden" name="hide" value="1"><label for="r-{{ $r->id }}">{{ __('admin.ads.stop_reason') }}</label><input id="r-{{ $r->id }}" name="reason" maxlength="300" required>
              <button type="submit">{{ __('admin.providers.hide') }}</button>
            @endif
          </form>
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
@include('admin.partials.pager', ['paginator' => $reviews])
@endif
@endsection
