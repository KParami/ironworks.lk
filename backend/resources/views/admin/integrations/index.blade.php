@extends('layouts.admin')
@section('title', __('admin.nav.integrations'))
@section('main_class', 'wide')
@section('content')
{{-- Launch settings (IW-121): read-only. Secrets are never shown here; they are set in the server .env file. --}}
<div class="card">
  <h1>{{ __('admin.nav.integrations') }}</h1>
  <p class="muted">{{ __('admin.int_intro') }}</p>
</div>
<table>
  <thead><tr><th>{{ __('admin.int_item') }}</th><th>{{ __('admin.int_state') }}</th><th>{{ __('admin.int_value') }}</th><th>{{ __('admin.int_todo') }}</th></tr></thead>
  <tbody>
  @foreach ($rows as [$key, $state, $value, $help])
    <tr id="int-{{ $key }}">
      <td><strong>{{ __('admin.int_'.$key) }}</strong></td>
      <td><span class="state {{ $state }}">{{ __('admin.int_s_'.$state) }}</span></td>
      <td><code>{{ $value }}</code></td>
      <td class="muted">@if ($help){{ __('admin.int_h_'.$help) }}@endif</td>
    </tr>
  @endforeach
  </tbody>
</table>
<p class="muted">{{ __('admin.int_cli') }} <code>php artisan ironworks:preflight</code></p>
@endsection
