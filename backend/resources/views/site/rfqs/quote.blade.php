@extends('site.layout')
@section('title', $q['number'])
@section('noindex', '1')
@section('content')
@php($r = $q['rfq'])
<p><a href="{{ route('site.rfqs.show', $r['id']) }}">← {{ $r['title'] }}</a></p>
<h1>{{ $q['supplier']['name'] }} · {{ __('site.mq_st_'.$q['status']) }}</h1>
@error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
@foreach (array_reverse($q['versions']) as $v)
  <details class="card" @if ($loop->first) open @endif>
    <summary>{{ __('site.mq_version', ['n' => $v['version']]) }} · {{ \Illuminate\Support\Carbon::parse($v['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}</summary>
    @include('site.rfqs._version', ['v' => $v, 'r' => $r])
  </details>
@endforeach
<div class="card" id="messages">
  <h2>{{ __('site.messages') }}</h2>
  <p class="muted">{{ __('site.messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $q['supplier']['name'] }}</strong>
      · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  @if (! in_array($q['status'], ['withdrawn'], true) && $r['status'] !== 'cancelled')
    <form method="post" action="{{ route('site.rfqs.message', $q['id']) }}">@csrf
      <label for="body">{{ __('site.write_message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
      <button class="btn" type="submit">{{ __('site.send') }}</button>
    </form>
  @endif
</div>
@include('site.safety._conversation', ['kind' => 'material_quote', 'id' => $q['id']])
@endsection
