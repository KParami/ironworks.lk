@extends('layouts.admin')
@section('title', __('admin.billing.methods_title'))
@section('content')
<h1>{{ __('admin.billing.methods_title') }}</h1>
<p class="muted">{{ __('admin.billing.methods_intro') }}</p>
<table>
  <thead><tr><th>{{ __('admin.billing.method') }}</th><th>{{ __('admin.billing.in_app') }}</th><th>{{ __('admin.billing.on_web') }}</th><th>{{ __('admin.finance.status') }}</th></tr></thead>
  <tbody>
  @foreach ($rows as $r)
    <tr>
      <td>{{ __('admin.billing.method_'.$r['code']) }}</td>
      <td>{{ $r['app'] ? __('admin.billing.on') : __('admin.billing.off') }}</td>
      <td>{{ $r['web'] ? __('admin.billing.on') : __('admin.billing.off') }}</td>
      <td>{{ __('admin.billing.state_'.$r['state']) }}@if (($r['app'] || $r['web']) && $r['state'] !== 'ready') <span class="pill">{{ __('admin.billing.switched_on_but_hidden') }}</span>@endif</td>
    </tr>
  @endforeach
  </tbody>
</table>
<p>{{ __('admin.billing.methods_how') }}</p>
@if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::ConfigView))<p><a href="{{ route('admin.settings.index') }}">{{ __('admin.billing.open_settings') }}</a></p>@endif

<div class="card">
  <h2>{{ __('admin.billing.qr_title') }}</h2>
  <p class="muted">{{ __('admin.billing.qr_intro') }}</p>
  @if ($activeQr)
    <p>{{ __('admin.billing.qr_active') }}</p>
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare) || $me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove))<img src="{{ route('admin.billing.methods.qr.image', $activeQr->id) }}" alt="{{ __('admin.billing.qr_title') }}" width="220">@endif
  @else
    <p>{{ __('admin.billing.qr_none') }}</p>
  @endif

  @if ($pendingQr)
    <h3>{{ __('admin.billing.qr_pending') }}</h3>
    <p>{{ __('admin.billing.qr_uploaded_by', ['name' => $pendingQr->uploader?->name]) }}@if ($pendingQr->note) · <span class="prewrap">{{ $pendingQr->note }}</span>@endif</p>
    <img src="{{ route('admin.billing.methods.qr.image', $pendingQr->id) }}" alt="{{ __('admin.billing.qr_pending') }}" width="220">
    @if ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinanceApprove) && $pendingQr->uploaded_by_staff_id !== $me->id)
      <form method="post" action="{{ route('admin.billing.methods.qr.decide', $pendingQr->id) }}">@csrf
        <label for="qnote">{{ __('admin.billing.staff_note') }}</label><input id="qnote" name="note" maxlength="300">
        <button class="primary" type="submit" name="approve" value="1">{{ __('admin.billing.qr_approve') }}</button>
        <button type="submit" name="approve" value="0">{{ __('admin.billing.reject_payment') }}</button>
      </form>
    @else
      <p class="muted">{{ __('admin.billing.waiting_other_person') }}</p>
    @endif
  @elseif ($me->hasPermission(\App\Domain\Staff\Support\StaffPermission::FinancePrepare))
    <form method="post" action="{{ route('admin.billing.methods.qr.upload') }}" enctype="multipart/form-data">@csrf
      <label for="qr">{{ __('admin.billing.qr_file') }}</label>
      <input id="qr" name="qr" type="file" accept="image/png,image/jpeg" required>
      <label for="qrnote">{{ __('admin.billing.qr_note') }}</label><input id="qrnote" name="note" maxlength="300">
      @foreach (['qr', 'note'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
      <button type="submit">{{ __('admin.billing.qr_upload') }}</button>
    </form>
  @endif
</div>
@endsection
