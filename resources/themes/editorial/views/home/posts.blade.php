@if ($posts->isNotEmpty())
    <section class="ed-section">
        <div class="ed-section-head">
            <div>
                @if ($section['title'])<h2 class="ed-h2">{{ $section['title'] }}</h2>@endif
                @if ($section['subtitle'])<p class="ed-muted ed-sub">{{ $section['subtitle'] }}</p>@endif
            </div>
            <a class="ed-pill" href="{{ route('store.posts.index') }}">Semua artikel</a>
        </div>
        <div class="ed-posts">
            @foreach ($posts as $post)
                <a class="ed-post" href="{{ route('store.posts.show', $post->slug) }}">
                    <span class="ed-post-img"><img src="{{ $post->image ? upload_url($post->image) : asset('assets/store/legacy/img/bgs.png') }}" alt="" loading="lazy"></span>
                    <span class="ed-muted ed-post-meta">@if ($post->category){{ $post->category }} · @endif{{ $post->published_at?->translatedFormat('j M Y') }}</span>
                    <span class="ed-post-title">{{ $post->title }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
