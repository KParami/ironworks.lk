@extends('site.layout')
@section('title', __('site.my_account'))
@section('noindex', '1')
@section('content')
<div class="narrow">
  <div class="card">
    <h1>{{ $user->profile?->display_name ? __('site.hello', ['name' => $user->profile->display_name]) : __('site.my_account') }}</h1>
    <p>{{ __('site.phone') }}: <strong>{{ $user->maskedPhone() }}</strong></p>
    @if ($user->status === \App\Domain\Identity\Models\User::STATUS_SUSPENDED)<p class="notice">{{ __('errors.account.suspended') }}</p>@endif
    @if ($user->status === \App\Domain\Identity\Models\User::STATUS_DELETION_PENDING)<p class="notice">{{ __('site.deletion_pending') }}</p>@endif
    <form method="post" action="{{ route('site.account.update') }}">@csrf
      <label for="display_name">{{ __('site.your_name') }}</label>
      <input id="display_name" name="display_name" maxlength="80" value="{{ old('display_name', $user->profile?->display_name) }}">
      @error('display_name')<p class="error" role="alert">{{ $message }}</p>@enderror
      <label for="preferred_locale">{{ __('site.language') }}</label>
      <select id="preferred_locale" name="preferred_locale">
        @foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $code => $name)
          <option value="{{ $code }}" @selected(old('preferred_locale', $user->preferred_locale) === $code)>{{ $name }}</option>
        @endforeach
      </select>
      <p class="muted">{{ __('site.language_help') }}</p>
      <button class="btn" type="submit">{{ __('site.save') }}</button>
    </form>
  </div>
  <div class="card" id="notify-channels">
    <h2>{{ __('site.notify_title') }}</h2>
    <form method="post" action="{{ route('site.account.email') }}">@csrf
      <label for="email">{{ __('site.email_label') }}</label>
      <input id="email" name="email" type="email" maxlength="190" value="{{ old('email', $user->email) }}">
      @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
      @if ($user->email)<p class="muted">✓ {{ __('site.email_is_verified') }}</p>@endif
      @if ($user->pending_email)<p class="notice">{{ __('site.email_pending', ['email' => $user->pending_email]) }}</p>@endif
      <p class="muted">{{ __('site.email_help') }}</p>
      <button class="btn secondary" type="submit">{{ __('site.save') }}</button>
    </form>
    <form method="post" action="{{ route('site.account.channels') }}">@csrf
      <label><input type="checkbox" name="sms" value="1" @checked($user->notify_sms)> {{ __('site.notify_by_sms') }}</label>
      <label><input type="checkbox" name="email" value="1" @checked($user->notify_email)> {{ __('site.notify_by_email') }}</label>
      <p class="muted">{{ __('site.notify_help') }}</p>
      <button class="btn secondary" type="submit">{{ __('site.save') }}</button>
    </form>
  </div>
  <div class="card">
    <h2>{{ __('site.profiles') }}</h2>
    <ul>
      @foreach ($actors as $a)
        <li>{{ $a->organization?->displayName() ?? ($user->profile?->display_name ?: __('site.personal_profile')) }}</li>
      @endforeach
    </ul>
    <p class="muted">{{ __('site.more_coming') }}</p>
  </div>
</div>
@endsection
