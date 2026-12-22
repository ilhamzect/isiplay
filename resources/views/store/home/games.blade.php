@php($perPage = max(4, (int) $section['per_page']))
<section class="home-section">
    @if ($section['title'])
        <div class="row mb-4 mt-5 px-2">
            <h5 class="text-white">{{ $section['title'] }}</h5>
        </div>
    @endif

    @if ($games->isEmpty())
        <div class="text-center py-5">
            <img src="{{ asset('assets/store/legacy/img/empty.png') }}" alt="" style="width: 50px;">
            <h6 class="mt-4">Belum ada game yang dijual.</h6>
        </div>
    @else
        @if ($section['filter'] && $types->count() > 1)
            <div class="filterGame mb-4">
                <div id="filterGame" class="d-flex gap-3">
                    <div id="filter_all" class="sidebar-menu-item active filterBtn"><a onclick="filterGame('all')">Semua</a></div>
                    @foreach ($types as $type => $label)
                        <div id="filter_{{ $type }}" class="sidebar-menu-item filterBtn"><a onclick="filterGame('{{ $type }}')">{{ $label }}</a></div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="row px-2" id="gameList">
            @foreach ($games as $game)
                @include('store.partials.game-card', ['game' => $game, 'hidden' => $loop->index >= $perPage])
            @endforeach
            @if ($games->count() > $perPage)
                <button type="button" class="mt-3 showmoreBtn" onclick="showMoreGames()"><span>Show More</span></button>
            @endif
        </div>
    @endif
</section>
