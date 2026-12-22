{{-- Poster card of the legacy theme. $hidden = rendered but shown only after "Show More". --}}
<div class="col-md-2 mb-4 col-6 {{ $game->type }}Item itemCard @if (! empty($hidden)) itemMore @endif" @if (! empty($hidden)) style="display:none" @endif>
    <div class="legacy-effect" style="background-image:url('{{ $game->image ? upload_url($game->image) : asset('assets/store/legacy/img/default.png') }}')">
        <a href="{{ route('store.game', $game) }}">
            <figure class="snip1107">
                <div style="width:13vw;height:100%;"></div>
                <figcaption>
                    <div class="captionName"><h3>{{ $game->name }}</h3></div>
                </figcaption>
            </figure>
        </a>
    </div>
</div>
