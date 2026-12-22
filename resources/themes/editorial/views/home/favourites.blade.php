@if ($favourites->isNotEmpty())
    <section class="ed-section">
        @if ($section['title'])
            <div class="ed-section-head"><h2 class="ed-h2">{{ $section['title'] }}</h2></div>
        @endif
        <div class="ed-grid">
            @foreach ($favourites as $game)
                @include('store.partials.game-card', ['game' => $game])
            @endforeach
        </div>
    </section>
@endif
