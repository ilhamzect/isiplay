{{-- Editorial game tile. $hidden = rendered but shown only after "Lihat semua". --}}
<a href="{{ route('store.game', $game) }}" class="ed-tile {{ $game->type }}Item itemCard @if (! empty($hidden)) itemMore @endif" @if (! empty($hidden)) style="display:none" @endif>
    <span class="ed-tile-img">
        <img src="{{ $game->image ? upload_url($game->image) : asset('assets/store/legacy/img/default.png') }}" alt="" loading="lazy">
    </span>
    <span class="ed-tile-name">{{ $game->name }}</span>
    <span class="ed-tile-sub">{{ $game->publisher ?: (\App\Models\Game::TYPES[$game->type] ?? '') }}</span>
</a>
