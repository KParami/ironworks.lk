@extends('layouts.admin')
@section('title', __('admin.nav.rentals'))
@section('main_class', 'wide')
@section('content')
@php($P = \App\Domain\Staff\Support\StaffPermission::class)
@php($geo = \App\Domain\Geo\Support\SriLankaGeo::DISTRICTS)
<h1>{{ __('admin.nav.rentals') }}</h1>
<p class="muted">{{ __('admin.rentals.intro') }}</p>
<p>
  <a href="{{ route('admin.rentals.index', ['tab' => 'items']) }}" @if ($tab === 'items') aria-current="page" @endif>{{ __('admin.rentals.items') }}</a> ·
  <a href="{{ route('admin.rentals.index', ['tab' => 'bookings']) }}" @if ($tab === 'bookings') aria-current="page" @endif>{{ __('admin.rentals.bookings') }}</a> ·
  <a href="{{ route('admin.rentals.index', ['tab' => 'disputes']) }}" @if ($tab === 'disputes') aria-current="page" @endif>{{ __('admin.rentals.disputes') }}</a>
</p>
@if ($tab === 'items')
  @if ($items->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.rentals.item') }}</th><th>{{ __('admin.providers.districts') }}</th><th>{{ __('admin.rentals.rate_day') }}</th><th>{{ __('admin.rentals.units') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($items as $i)
      <tr>
        <td><strong>{{ $i->title }}</strong><br>{{ $i->category->label() }} · {{ \App\Domain\Rentals\Services\RentalPresenter::providerName($i->actor_id) }}
          <br><span class="muted prewrap">{{ \Illuminate\Support\Str::limit($i->description, 300) }}</span>
          <br><span class="pill">{{ $i->published ? __('admin.rentals.published') : __('admin.rentals.draft') }}</span>
          @if ($i->hidden_reason)<span class="pill">{{ __('admin.requests.hidden_label') }}: {{ $i->hidden_reason }}</span>@endif</td>
        <td>{{ $geo[$i->district][app()->getLocale()] ?? $i->district }}@if ($i->area) · {{ $i->area }}@endif</td>
        <td>LKR {{ number_format((float) $i->rate_day, 2) }}</td>
        <td>{{ $i->units_count }}</td>
        <td>
          @if ($me->hasPermission($P::ModerationAct))
            <form method="post" action="{{ route('admin.rentals.hide', $i->id) }}">@csrf
              @if ($i->hidden_at)
                <input type="hidden" name="hide" value="0"><button type="submit">{{ __('admin.providers.show') }}</button>
              @else
                <input type="hidden" name="hide" value="1"><label for="h-{{ $i->id }}">{{ __('admin.ads.stop_reason') }}</label><input id="h-{{ $i->id }}" name="reason" maxlength="300" required>
                <button type="submit">{{ __('admin.providers.hide') }}</button>
              @endif
            </form>
          @endif
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $items])
  @endif
@elseif ($tab === 'bookings')
  <p>
    @foreach (\App\Http\Controllers\Admin\RentalController::STATUSES as $st)
      <a href="{{ route('admin.rentals.index', ['tab' => 'bookings', 'status' => $st]) }}" @if ($status === $st) aria-current="page" @endif>{{ __('admin.rentals.status_'.$st) }} ({{ $counts[$st] ?? 0 }})</a>@if (! $loop->last) · @endif
    @endforeach
  </p>
  @if ($bookings->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.rentals.item') }}</th><th>{{ __('admin.rentals.dates') }}</th><th>{{ __('admin.rentals.amount') }}</th></tr></thead>
    <tbody>
    @foreach ($bookings as $b)
      <tr>
        <td><code>{{ $b->number }}</code></td>
        <td>{{ $b->item->title }} × {{ $b->quantity }}<br><span class="muted">{{ $geo[$b->site_district][app()->getLocale()] ?? $b->site_district }}</span></td>
        <td>{{ $b->start_date->toDateString() }} → {{ $b->end_date->toDateString() }}</td>
        <td>LKR {{ number_format((float) $b->rental_amount, 2) }}@if ($b->deposit_amount)<br><span class="muted">{{ __('admin.rentals.deposit') }} LKR {{ number_format((float) $b->deposit_amount, 2) }}</span>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $bookings])
  @endif
@else
  <p class="muted">{{ __('admin.rentals.disputes_help') }}</p>
  @if ($disputes->isEmpty())<p class="muted">{{ __('admin.empty') }}</p>@else
  <table>
    <thead><tr><th>{{ __('admin.ads.number') }}</th><th>{{ __('admin.rentals.charge') }}</th><th>{{ __('admin.rentals.amount') }}</th><th>{{ __('admin.rentals.customer_says') }}</th></tr></thead>
    <tbody>
    @foreach ($disputes as $c)
      @php($b = \App\Domain\Rentals\Models\RentalBooking::query()->find($c->booking_id))
      <tr><td><code>{{ $b?->number }}</code></td><td>{{ $c->kind }} — {{ $c->description }}</td><td>LKR {{ number_format((float) $c->amount, 2) }}</td><td class="prewrap">{{ $c->customer_note }}</td></tr>
    @endforeach
    </tbody>
  </table>
  @include('admin.partials.pager', ['paginator' => $disputes])
  @endif
@endif
@endsection
