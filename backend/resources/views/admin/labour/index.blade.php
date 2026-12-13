@extends('layouts.admin')
@section('title', __('admin.nav.labour'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
@php($geo = \App\Domain\Geo\Support\SriLankaGeo::DISTRICTS)
<h1>{{ __('admin.nav.labour') }}</h1>
<p class="muted">{{ __('admin.labour.intro') }}</p>
<p>
  <a href="{{ route('admin.labour.index', ['tab' => 'requests']) }}" @if ($tab === 'requests') aria-current="page" @endif>{{ __('admin.labour.requests') }}</a> ·
  <a href="{{ route('admin.labour.index', ['tab' => 'disputes']) }}" @if ($tab === 'disputes') aria-current="page" @endif>{{ __('admin.labour.disputes') }}</a> ·
  <a href="{{ route('admin.labour.index', ['tab' => 'incidents']) }}" @if ($tab === 'incidents') aria-current="page" @endif>{{ __('admin.labour.incidents') }}</a>
</p>
@if ($tab === 'requests')
  <p>
    @foreach (\App\Http\Controllers\Admin\LabourController::STATUSES as $st)
      <a href="{{ route('admin.labour.index', ['tab' => 'requests', 'status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.labour.status_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
    @endforeach
  </p>
  @if ($requests->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.labour.request') }}</th><th>{{ __('admin.labour.dates') }}</th><th>{{ __('admin.labour.offers') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($requests as $r)
      <tr>
        <td><code>{{ $r->number }}</code></td>
        <td><strong>{{ $r->title }}</strong><br><span class="muted">{{ $geo[$r->district][app()->getLocale()] ?? $r->district }}</span>
          <br><span class="muted prewrap">{{ \Illuminate\Support\Str::limit($r->description, 300) }}</span>
          <br>@foreach ($r->positions as $p)<span class="pill">{{ \App\Domain\Catalog\Models\Category::query()->where('code', $p['skill'])->first()?->label() ?? $p['skill'] }} × {{ $p['quantity'] }}</span> @endforeach
          @if ($r->hidden_reason)<span class="pill">{{ __('admin.requests.hidden_label') }}: {{ $r->hidden_reason }}</span>@endif</td>
        <td>{{ $r->start_date->toDateString() }} → {{ $r->end_date->toDateString() }}</td>
        <td>{{ $r->offers_count }}</td>
        <td>
          @if ($me->hasPermission($P::ModerationAct))
            <form method="post" action="{{ route('admin.labour.hide', $r->id) }}">@csrf
              @if ($r->hidden_at)
                <input type="hidden" name="hide" value="0"><button type="submit">{{ __('admin.providers.show') }}</button>
              @else
                <input type="hidden" name="hide" value="1"><label for="h-{{ $r->id }}">{{ __('admin.ads.stop_reason') }}</label><input id="h-{{ $r->id }}" name="reason" maxlength="300" required>
                <button type="submit">{{ __('admin.providers.hide') }}</button>
              @endif
            </form>
          @endif
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $requests])
  @endif
@elseif ($tab === 'incidents')
  <p class="muted">{{ __('admin.labour.incidents_help') }}</p>
  @if ($incidents->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.labour.incident_kind') }}</th><th>{{ __('admin.labour.day') }}</th><th>{{ __('admin.labour.incident_what') }}</th></tr></thead>
    <tbody>
    @foreach ($incidents as $i)
      <tr><td><code>{{ \App\Domain\Labour\Models\LabourRequest::query()->find($i->request_id)?->number }}</code><br><span class="muted">{{ __('admin.labour.side_'.$i->side) }}</span></td>
        <td>@if (in_array($i->kind, ['injury', 'unsafe_condition'], true))<span class="pill">{{ __('admin.labour.kind_'.$i->kind) }}</span>@else{{ __('admin.labour.kind_'.$i->kind) }}@endif</td>
        <td>{{ $i->occurred_on->toDateString() }}</td>
        <td class="prewrap">{{ $i->description }}@if ($i->action_taken)<br><span class="muted">{{ $i->action_taken }}</span>@endif</td></tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $incidents])
  @endif
@else
  <p class="muted">{{ __('admin.labour.disputes_help') }}</p>
  @if ($disputes->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.labour.worker') }}</th><th>{{ __('admin.labour.day') }}</th><th>{{ __('admin.labour.reason') }}</th></tr></thead>
    <tbody>
    @foreach ($disputes as $a)
      @php($r = \App\Http\Controllers\Admin\LabourController::requestFor($a))
      <tr><td><code>{{ $r?->number }}</code></td><td>{{ $r?->worker_name }}</td><td>{{ $a->work_date->toDateString() }} · {{ __('admin.labour.att_'.$a->status) }} (r{{ $a->revision }})</td>
        <td class="prewrap">{{ $a->customer_note }}</td></tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $disputes])
  @endif
@endif
@endsection
