@if ($trending->isNotEmpty())
    <section class="home-section">
        <div class="row mb-2 mt-4 px-2">
            @if ($section['title'])
                <h5 class="text-white"><i class="fa-solid fa-fire-flame-curved"></i> &nbsp; {{ $section['title'] }}</h5>
            @endif
            @if ($section['subtitle'])
                <span>{{ $section['subtitle'] }}</span>
            @endif
        </div>
        <div id="trending" class="row mb-4 mt-4 px-2">
            @foreach ($trending as $game)
                <div class="trendingSlide col-md-3 col-12">
                    <a class="trendWrapper legacy-effect" href="{{ route('store.game', $game) }}">
                        <div class="trendingItem row align-items-center">
                            <div class="trendThumb col-3 px-0">
                                <img src="{{ $game->image ? upload_url($game->image) : asset('assets/store/legacy/img/default.png') }}" alt="">
                            </div>
                            <div class="trendTitle col-9">{{ $game->name }}</div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    </section>
@endif
