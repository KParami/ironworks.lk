@extends('site.layout')
@section('title', __('site.messages'))
@section('noindex', '1')
@section('content')
<p><a href="{{ route('site.requests.show', $requestId) }}">← {{ __('site.back') }}</a></p>
<div class="narrow card">
  <h1>{{ __('site.messages') }} — {{ $q['provider']['name'] }}</h1>
  <p class="muted">{{ __('site.messages_private') }}</p>
  @forelse ($messages as $m)
    <p class="{{ $m['mine'] ? '' : 'muted' }}"><strong>{{ $m['mine'] ? __('site.you') : $q['provider']['name'] }}</strong>
      · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Asia/Colombo')->format('Y-m-d H:i') }}<br><span class="prewrap">{{ $m['body'] }}</span></p>
  @empty
    <p>{{ __('site.no_messages') }}</p>
  @endforelse
  @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('site.quotes.send', $q['id']) }}">@csrf
    <label for="body">{{ __('site.write_message') }}</label>
    <textarea id="body" name="body" rows="3" maxlength="2000" required></textarea>
    @error('body')<p class="error">{{ $message }}</p>@enderror
    <button class="btn" type="submit">{{ __('site.send') }}</button>
  </form>
</div>
@include('site.safety._conversation', ['kind' => 'quote', 'id' => $q['id']])
@endsection
