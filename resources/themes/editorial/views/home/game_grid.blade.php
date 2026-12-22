@php($grid = $games->where('type', $section['game_type'])->take(max(1, (int) $section['limit'])))
@if ($grid->isNotEmpty())
    <section class="ed-section">
        @if ($section['title'])
            <div class="ed-section-head"><h2 class="ed-h2">{{ $section['title'] }}</h2></div>
        @endif
        <div class="ed-grid">
            @foreach ($grid as $game)
                @include('store.partials.game-card', ['game' => $game])
            @endforeach
        </div>
    </section>
@endif
