@php($perPage = max(4, (int) $section['per_page']))
<section class="ed-section">
    <div class="ed-section-head">
        @if ($section['title'])<h2 class="ed-h2">{{ $section['title'] }}</h2>@endif
        @if ($games->isNotEmpty() && $section['filter'] && $types->count() > 1)
            <div class="ed-filters" role="group" aria-label="Filter">
                <button type="button" class="ed-filter is-active" data-type="all" aria-pressed="true" onclick="filterGame('all')">Semua</button>
                @foreach ($types as $type => $label)
                    <button type="button" class="ed-filter" data-type="{{ $type }}" aria-pressed="false" onclick="filterGame('{{ $type }}')">{{ $label }}</button>
                @endforeach
            </div>
        @endif
    </div>

    @if ($games->isEmpty())
        <p class="ed-empty">Belum ada game yang dijual.</p>
    @else
        <div class="ed-grid" id="gameList">
            @foreach ($games as $game)
                @include('store.partials.game-card', ['game' => $game, 'hidden' => $loop->index >= $perPage])
            @endforeach
        </div>
        @if ($games->count() > $perPage)
            <div class="ed-more"><button type="button" class="ed-pill" onclick="showMoreGames()">Lihat semua ({{ $games->count() }})</button></div>
        @endif
    @endif
</section>
