@extends('layouts.admin')
@section('title', __('admin.billing.new_invoice'))
@section('main_class', 'wide')
@section('content')
<div class="card">
  <h1>{{ __('admin.billing.new_invoice') }}</h1>
  <p class="muted">{{ __('admin.billing.new_hint') }}</p>
  <form method="get" action="{{ route('admin.billing.create') }}" class="row">
    <div><label for="actor">{{ __('admin.billing.profile_id') }}</label><input id="actor" name="actor" maxlength="36" value="{{ request('actor') }}"></div>
    <div><button type="submit">{{ __('admin.billing.find_profile') }}</button></div>
  </form>
  @if ($actor)
    <p>{{ __('admin.billing.bill_to') }}: <strong>{{ $actor->organization?->displayName() ?? $actor->user?->profile?->display_name ?? '—' }}</strong> <code>{{ $actor->id }}</code></p>
    <form method="post" action="{{ route('admin.billing.store') }}">@csrf
      <input type="hidden" name="actor_id" value="{{ $actor->id }}">
      <label for="purpose">{{ __('admin.billing.purpose') }}</label>
      <select id="purpose" name="purpose">@foreach (\App\Domain\Billing\Models\Invoice::PURPOSES as $p)<option value="{{ $p }}" @selected(old('purpose') === $p)>{{ __('admin.billing.purpose_'.$p) }}</option>@endforeach</select>
      <table>
        <thead><tr><th>{{ __('admin.billing.line_description') }}</th><th>{{ __('admin.billing.qty') }}</th><th>{{ __('admin.billing.unit_price') }}</th><th>{{ __('admin.billing.discount') }}</th><th>{{ __('admin.billing.tax_rate') }}</th></tr></thead>
        <tbody>
        @for ($i = 0; $i < 5; $i++)
          <tr>
            <td><input name="lines[{{ $i }}][description]" maxlength="300" aria-label="{{ __('admin.billing.line_description') }} {{ $i + 1 }}" value="{{ old("lines.$i.description") }}"></td>
            <td><input name="lines[{{ $i }}][quantity]" inputmode="numeric" aria-label="{{ __('admin.billing.qty') }} {{ $i + 1 }}" value="{{ old("lines.$i.quantity", 1) }}"></td>
            <td><input name="lines[{{ $i }}][unit_price]" inputmode="decimal" aria-label="{{ __('admin.billing.unit_price') }} {{ $i + 1 }}" value="{{ old("lines.$i.unit_price") }}"></td>
            <td><input name="lines[{{ $i }}][discount]" inputmode="decimal" aria-label="{{ __('admin.billing.discount') }} {{ $i + 1 }}" value="{{ old("lines.$i.discount", '0') }}"></td>
            <td><input name="lines[{{ $i }}][tax_rate]" inputmode="decimal" aria-label="{{ __('admin.billing.tax_rate') }} {{ $i + 1 }}" value="{{ old("lines.$i.tax_rate", '0') }}"></td>
          </tr>
        @endfor
        </tbody>
      </table>
      <p class="muted">{{ __('admin.billing.tax_hint') }}</p>
      <label for="notes">{{ __('admin.billing.notes') }}</label>
      <textarea id="notes" name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
      @foreach ($errors->keys() as $k)@if ($k !== 'action')<p class="error">{{ $errors->first($k) }}</p>@endif @endforeach
      <button class="primary" type="submit">{{ __('admin.billing.issue') }}</button>
    </form>
  @endif
</div>
@endsection
