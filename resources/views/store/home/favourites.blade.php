@if ($favourites->isNotEmpty())
    <section class="home-section">
        @if ($section['title'])
            <div class="row mb-2 mt-4 px-2">
                <h5 class="text-white"><i class="fa-solid fa-star"></i> &nbsp; {{ $section['title'] }}</h5>
            </div>
        @endif
        <div class="row mb-4 mt-4 px-2">
            @foreach ($favourites as $game)
                @include('store.partials.game-card', ['game' => $game])
            @endforeach
        </div>
    </section>
@endif
