@extends('layouts.admin')
@section('title', __('admin.nav.materials'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
@php($geo = \App\Domain\Geo\Support\SriLankaGeo::DISTRICTS)
<h1>{{ __('admin.nav.materials') }}</h1>
<p class="muted">{{ __('admin.materials.intro') }}</p>
<p>
  <a href="{{ route('admin.materials.index', ['tab' => 'products']) }}" @if ($tab === 'products') aria-current="page" @endif>{{ __('admin.materials.products') }}</a> ·
  <a href="{{ route('admin.materials.index', ['tab' => 'orders']) }}" @if ($tab === 'orders') aria-current="page" @endif>{{ __('admin.materials.orders') }}</a> ·
  <a href="{{ route('admin.materials.index', ['tab' => 'issues']) }}" @if ($tab === 'issues') aria-current="page" @endif>{{ __('admin.materials.issues') }}</a>
</p>
@if ($tab === 'products')
  @if ($products->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.materials.product') }}</th><th>{{ __('admin.providers.districts') }}</th><th>{{ __('admin.materials.price') }}</th><th>{{ __('admin.materials.stock') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($products as $p)
      <tr>
        <td><strong>{{ $p->name }}</strong><br>{{ $p->category->label() }} · {{ \App\Domain\Rentals\Services\RentalPresenter::providerName($p->actor_id) }}
          <br><span class="muted prewrap">{{ \Illuminate\Support\Str::limit($p->description, 300) }}</span>
          <br><span class="pill">{{ $p->published ? __('admin.rentals.published') : __('admin.rentals.draft') }}</span>
          @if ($p->hidden_reason)<span class="pill">{{ __('admin.requests.hidden_label') }}: {{ $p->hidden_reason }}</span>@endif</td>
        <td>{{ $geo[$p->district][app()->getLocale()] ?? $p->district }}</td>
        <td>@if ($p->pricing === 'fixed')LKR {{ \App\Support\Money::format($p->price) }} / {{ $p->unit }}@else{{ __('admin.materials.quote_only') }}@endif</td>
        <td>{{ \App\Support\Quantity::normal((string) $p->stock) }} {{ $p->unit }}</td>
        <td>
          @if ($me->hasPermission($P::ModerationAct))
            <form method="post" action="{{ route('admin.materials.hide', $p->id) }}">@csrf
              @if ($p->hidden_at)
                <input type="hidden" name="hide" value="0"><button type="submit">{{ __('admin.providers.show') }}</button>
              @else
                <input type="hidden" name="hide" value="1"><label for="h-{{ $p->id }}">{{ __('admin.ads.stop_reason') }}</label><input id="h-{{ $p->id }}" name="reason" maxlength="300" required>
                <button type="submit">{{ __('admin.providers.hide') }}</button>
              @endif
            </form>
          @endif
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $products])
  @endif
@elseif ($tab === 'orders')
  <p>
    @foreach (\App\Http\Controllers\Admin\MaterialController::STATUSES as $st)
      <a href="{{ route('admin.materials.index', ['tab' => 'orders', 'status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.materials.status_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
    @endforeach
  </p>
  @if ($orders->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.materials.product') }}</th><th>{{ __('admin.materials.quantity') }}</th><th>{{ __('admin.rentals.amount') }}</th></tr></thead>
    <tbody>
    @foreach ($orders as $o)
      <tr><td><code>{{ $o->number }}</code></td><td>{{ $o->product_name }}<br><span class="muted">{{ $geo[$o->site_district][app()->getLocale()] ?? $o->site_district }} · {{ $o->fulfilment }}</span></td>
        <td>{{ \App\Support\Quantity::normal((string) $o->delivered_qty) }} / {{ \App\Support\Quantity::normal((string) $o->quantity) }} {{ $o->unit }}</td>
        <td>LKR {{ \App\Support\Money::format($o->total) }}</td></tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $orders])
  @endif
@else
  <p class="muted">{{ __('admin.materials.issues_help') }}</p>
  @if ($issues->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.materials.problem') }}</th><th>{{ __('admin.materials.wants') }}</th></tr></thead>
    <tbody>
    @foreach ($issues as $i)
      @php($o = \App\Domain\Materials\Models\MaterialOrder::query()->find($i->order_id))
      <tr><td><code>{{ $o?->number }}</code></td><td>{{ $i->kind }} — <span class="prewrap">{{ $i->description }}</span></td><td>{{ $i->wants }}</td></tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $issues])
  @endif
@endif
@endsection
