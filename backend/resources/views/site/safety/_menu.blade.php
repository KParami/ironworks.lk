{{-- Report this item / block its owner (IW-095w). Needs $type, $id, $ownerId, $ownerName. Hidden on own content. --}}
@if ($siteSafety && $siteUser && $siteUser->personalActor?->id !== $ownerId)
<details class="card" id="report" @if ($errors->has('safety') || old('target_id') === $id) open @endif>
  <summary>{{ __('site.sf_title') }}</summary>
  @error('safety')<p class="error" role="alert">{{ $message }}</p>@enderror
  <p class="muted">{{ __('site.sf_tip') }}</p>
  <form method="post" action="{{ route('site.safety.report') }}">@csrf
    <input type="hidden" name="target_type" value="{{ $type }}"><input type="hidden" name="target_id" value="{{ $id }}">
    <label for="sf-reason">{{ __('site.sf_reason') }}</label>
    <select id="sf-reason" name="reason" required>
      <option value="">—</option>
      @foreach (\App\Domain\Trust\Services\SafetyService::REASONS as $r)<option value="{{ $r }}" @selected(old('reason') === $r)>{{ __('site.sf_r_'.$r) }}</option>@endforeach
    </select>
    <label for="sf-details">{{ __('site.sf_details') }}</label><textarea id="sf-details" name="details" rows="3" maxlength="2000">{{ old('details') }}</textarea>
    <p class="muted">{{ __('site.sf_private') }}</p>
    <button class="btn secondary" type="submit">{{ __('site.sf_send') }}</button>
  </form>
  <form method="post" action="{{ route('site.safety.block-target') }}">@csrf
    <input type="hidden" name="target_type" value="{{ $type }}"><input type="hidden" name="target_id" value="{{ $id }}">
    <p class="muted">{{ __('site.sf_block_help') }}</p>
    <button class="link" type="submit">{{ __('site.sf_block', ['name' => $ownerName]) }}</button>
  </form>
</details>
@endif
