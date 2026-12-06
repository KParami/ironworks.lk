@extends('layouts.admin')
@section('title', __('admin.finance.categories'))
@section('content')
<h1>{{ __('admin.finance.categories') }}</h1>
<table>
  <thead><tr><th>{{ __('admin.finance.kind') }}</th><th>Code</th><th>en</th><th>si</th><th>ta</th><th>{{ __('admin.finance.status') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($categories as $c)
    <tr>
      <td>{{ __('admin.finance.kind_'.$c->kind) }}</td><td><code>{{ $c->code }}</code></td>
      <td>{{ $c->name['en'] ?? '' }}</td><td lang="si">{{ $c->name['si'] ?? '' }}</td><td lang="ta">{{ $c->name['ta'] ?? '' }}</td>
      <td>{{ $c->active ? __('admin.finance.category_on') : __('admin.finance.category_off') }}</td>
      <td>@if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove))<form method="post" action="{{ route('admin.finance.categories.toggle', $c->id) }}">@csrf<button class="link" type="submit">{{ $c->active ? __('admin.finance.switch_off') : __('admin.finance.switch_on') }}</button></form>@endif</td>
    </tr>
  @endforeach
  </tbody>
</table>
@if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove))
<div class="card">
  <h2>{{ __('admin.finance.add_category') }}</h2>
  <form method="post" action="{{ route('admin.finance.categories.store') }}">@csrf
    <div class="row">
      <div><label for="code">Code</label><input id="code" name="code" maxlength="40" pattern="[a-z][a-z0-9_]{2,39}" value="{{ old('code') }}" required></div>
      <div><label for="ckind">{{ __('admin.finance.kind') }}</label><select id="ckind" name="kind">@foreach (['income', 'expense'] as $k)<option value="{{ $k }}">{{ __('admin.finance.kind_'.$k) }}</option>@endforeach</select></div>
    </div>
    @foreach (['en', 'si', 'ta'] as $loc)
      <label for="name-{{ $loc }}">{{ $loc }}</label><input id="name-{{ $loc }}" name="name[{{ $loc }}]" lang="{{ $loc }}" maxlength="80" value="{{ old('name.'.$loc) }}" required>
    @endforeach
    @foreach (['code', 'kind', 'name.en', 'name.si', 'name.ta'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
    <button class="primary" type="submit">{{ __('admin.finance.add_category') }}</button>
  </form>
</div>
@endif
@endsection
