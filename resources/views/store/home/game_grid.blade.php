@php($grid = $games->where('type', $section['game_type'])->take(max(1, (int) $section['limit'])))
@if ($grid->isNotEmpty())
    <section class="home-section">
        @if ($section['title'])
            <div class="row mb-2 mt-5 px-2">
                <h5 class="text-white">{{ $section['title'] }}</h5>
            </div>
        @endif
        <div class="row mb-4 mt-4 px-2">
            @foreach ($grid as $game)
                @include('store.partials.game-card', ['game' => $game])
            @endforeach
        </div>
    </section>
@endif
