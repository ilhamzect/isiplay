@if ($trending->isNotEmpty())
    <section class="ed-section">
        @if ($section['title'] || $section['subtitle'])
            <div class="ed-section-head">
                <div>
                    @if ($section['title'])<h2 class="ed-h2">{{ $section['title'] }}</h2>@endif
                    @if ($section['subtitle'])<p class="ed-muted ed-sub">{{ $section['subtitle'] }}</p>@endif
                </div>
            </div>
        @endif
        <div class="ed-trending">
            @foreach ($trending as $game)
                @php($picture = $game->banner ?: $game->image)
                <a class="ed-trend" href="{{ route('store.game', $game) }}">
                    <img src="{{ $picture ? upload_url($picture) : asset('assets/store/legacy/img/default.png') }}" alt="" loading="lazy">
                    <span class="ed-trend-name"><span>{{ $game->name }}</span><span aria-hidden="true">→</span></span>
                </a>
            @endforeach
        </div>
    </section>
@endif
