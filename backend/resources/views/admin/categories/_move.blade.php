{{-- ▲ ▼ display order (IW-107); the server checks rights, step-up and the neighbour. --}}
<span class="move" id="move-{{ $item->code }}">
  <form method="post" action="{{ route('admin.categories.move', [$item->id, 'up']) }}" class="inline">@csrf
    <button type="submit" @disabled($first) aria-label="{{ __('admin.categories.move_up') }}: {{ $item->code }}" title="{{ __('admin.categories.move_up') }}">▲</button></form>
  <form method="post" action="{{ route('admin.categories.move', [$item->id, 'down']) }}" class="inline">@csrf
    <button type="submit" @disabled($last) aria-label="{{ __('admin.categories.move_down') }}: {{ $item->code }}" title="{{ __('admin.categories.move_down') }}">▼</button></form>
</span>
