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
