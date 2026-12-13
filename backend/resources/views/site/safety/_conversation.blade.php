{{-- Report or block the other side of this conversation (IW-096). Needs $kind, $id. The server works out who that is. --}}
@if ($siteSafety && $siteUser)
<details class="card" id="report-conversation" @if ($errors->has('safety')) open @endif>
  <summary>{{ __('site.sf_conv_title') }}</summary>
  @error('safety')<p class="error" role="alert">{{ $message }}</p>@enderror
  <p class="muted">{{ __('site.sf_tip') }}</p>
  <form method="post" action="{{ route('site.safety.report') }}">@csrf
    <input type="hidden" name="target_type" value="conversation"><input type="hidden" name="target_id" value="{{ $id }}"><input type="hidden" name="conversation_kind" value="{{ $kind }}">
    <label for="sfc-reason">{{ __('site.sf_reason') }}</label>
    <select id="sfc-reason" name="reason" required>
      <option value="">—</option>
      @foreach (\App\Domain\Trust\Services\SafetyService::REASONS as $r)<option value="{{ $r }}">{{ __('site.sf_r_'.$r) }}</option>@endforeach
    </select>
    <label for="sfc-details">{{ __('site.sf_details') }}</label><textarea id="sfc-details" name="details" rows="3" maxlength="2000"></textarea>
    <label><input type="checkbox" name="include_messages" value="1"> {{ __('site.sf_include_messages') }}</label>
    <p class="muted">{{ __('site.sf_private') }}</p>
    <button class="btn secondary" type="submit">{{ __('site.sf_send') }}</button>
  </form>
  <form method="post" action="{{ route('site.safety.block-target') }}">@csrf
    <input type="hidden" name="target_type" value="conversation"><input type="hidden" name="target_id" value="{{ $id }}"><input type="hidden" name="conversation_kind" value="{{ $kind }}">
    <p class="muted">{{ __('site.sf_block_help') }}</p>
    <button class="link" type="submit">{{ __('site.sf_block_other') }}</button>
  </form>
</details>
@endif
