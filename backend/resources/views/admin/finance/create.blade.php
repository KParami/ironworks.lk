@extends('layouts.admin')
@section('title', __('admin.finance.new_entry'))
@section('content')
<div class="card">
  <h1>{{ __('admin.finance.new_entry') }}</h1>
  <p class="muted">{{ __('admin.finance.new_hint') }}</p>
  <form method="post" action="{{ route('admin.finance.store') }}">@csrf
    <label for="kind">{{ __('admin.finance.kind') }}</label>
    <select id="kind" name="kind" required>@foreach (['income', 'expense'] as $k)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ __('admin.finance.kind_'.$k) }}</option>@endforeach</select>
    <label for="category_id">{{ __('admin.finance.category') }}</label>
    <select id="category_id" name="category_id" required>
      @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id') === $c->id)>{{ __('admin.finance.kind_'.$c->kind) }} · {{ $c->label() }}</option>@endforeach
    </select>
    <label for="amount">{{ __('admin.finance.amount_lkr') }}</label>
    <input id="amount" name="amount" inputmode="decimal" pattern="\d{1,12}(\.\d{1,2})?" value="{{ old('amount') }}" required>
    <label for="occurred_on">{{ __('admin.finance.date') }}</label>
    <input id="occurred_on" name="occurred_on" type="date" value="{{ old('occurred_on', now('Asia/Colombo')->toDateString()) }}" required>
    <label for="description">{{ __('admin.finance.description') }}</label>
    <textarea id="description" name="description" rows="2" minlength="3" maxlength="500" required>{{ old('description') }}</textarea>
    <label for="counterparty">{{ __('admin.finance.counterparty') }}</label>
    <input id="counterparty" name="counterparty" maxlength="160" value="{{ old('counterparty') }}">
    <label for="reference">{{ __('admin.finance.reference') }}</label>
    <input id="reference" name="reference" maxlength="80" value="{{ old('reference') }}">
    @foreach (['kind', 'category_id', 'amount', 'occurred_on', 'description', 'counterparty', 'reference'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
    <button class="primary" type="submit">{{ __('admin.finance.record') }}</button>
  </form>
</div>
@endsection
