@extends('site.layout')
@section('title', $u['code'])
@section('noindex', '1')
@section('content')
@include('site.business.rt._nav')
<p><a href="{{ route('site.biz.rt.item', $itemId) }}">← {{ __('site.back') }}</a></p>
<div class="card">
  <h1>{{ $u['code'] }} <span class="pill">{{ __('site.rt_ustatus_'.$u['status']) }}</span></h1>
  @if ($u['condition_note'])<p>{{ $u['condition_note'] }}</p>@endif
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('site.biz.rt.unit.log', $u['id']) }}" class="bz-3">@csrf
    <div><label for="kind">{{ __('site.hw_reason') }}</label><select id="kind" name="kind"><option value="maintenance">{{ __('site.rt_log_maintenance') }}</option><option value="repair">{{ __('site.rt_log_repair') }}</option></select></div>
    <div><label for="note">{{ __('site.bz_note') }}</label><input id="note" name="note" required minlength="3" maxlength="500"></div>
    <div><button class="btn secondary" type="submit">{{ __('site.rt_add_log') }}</button></div>
  </form>
  <table class="bz-table"><thead><tr><th>{{ __('site.hw_when') }}</th><th>{{ __('site.hw_reason') }}</th><th>{{ __('site.bz_note') }}</th></tr></thead><tbody>
    @forelse (array_reverse($logs) as $l)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($l['at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}</td><td>{{ __('site.rt_log_'.$l['kind']) }}</td><td>{{ $l['note'] }}</td></tr>
    @empty
      <tr><td colspan="3">{{ __('site.rt_no_log') }}</td></tr>
    @endforelse
  </tbody></table>
</div>
@endsection
