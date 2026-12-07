{{-- Fields of one advert place (IW-071b). $p = placement or null (new), $id = unique suffix for labels. --}}
@php($own = old('placement_id') === $id)
@foreach (['en' => 'English', 'si' => 'සිංහල', 'ta' => 'தமிழ்'] as $loc => $lang)
  <label for="name-{{ $loc }}-{{ $id }}">{{ __('admin.ads.place_name', ['lang' => $lang]) }}</label>
  <input id="name-{{ $loc }}-{{ $id }}" name="name[{{ $loc }}]" maxlength="80" value="{{ $own ? old('name.'.$loc) : ($p?->name[$loc] ?? '') }}" @if ($loc === 'en') required @endif>
@endforeach
<label for="surface-{{ $id }}">{{ __('admin.ads.surface') }}</label>
<select id="surface-{{ $id }}" name="surface">
  @foreach (['app', 'web', 'both'] as $sf)<option value="{{ $sf }}" @selected(($own ? old('surface') : ($p?->surface ?? 'app')) === $sf)>{{ __('admin.ads.surface_'.$sf) }}</option>@endforeach
</select>
<label for="w-{{ $id }}">{{ __('admin.ads.width') }}</label><input id="w-{{ $id }}" name="image_width" type="number" min="100" max="4000" value="{{ $own ? old('image_width') : ($p?->image_width ?? 1200) }}" required>
<label for="h-{{ $id }}">{{ __('admin.ads.height') }}</label><input id="h-{{ $id }}" name="image_height" type="number" min="100" max="4000" value="{{ $own ? old('image_height') : ($p?->image_height ?? 400) }}" required>
<label for="slots-{{ $id }}">{{ __('admin.ads.slots') }}</label><input id="slots-{{ $id }}" name="slots" type="number" min="1" max="20" value="{{ $own ? old('slots') : ($p?->slots ?? 3) }}" required>
<label for="price-{{ $id }}">{{ __('admin.ads.price_per_day') }}</label><input id="price-{{ $id }}" name="price_per_day" inputmode="decimal" value="{{ $own ? old('price_per_day') : $p?->price_per_day }}" placeholder="{{ __('admin.ads.not_for_sale') }}">
<label for="active-{{ $id }}">{{ __('admin.ads.active') }}</label>
<select id="active-{{ $id }}" name="active">
  <option value="1" @selected($own ? old('active') === '1' : ($p?->active ?? true))>{{ __('admin.billing.on') }}</option>
  <option value="0" @selected($own ? old('active') === '0' : ! ($p?->active ?? true))>{{ __('admin.billing.off') }}</option>
</select>
