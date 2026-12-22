@if ($posts->isNotEmpty())
    <section class="home-section" id="artikelContainer">
        <div class="row mb-2 mt-5 px-2">
            @if ($section['title'])
                <h5><strong>{{ $section['title'] }}</strong></h5>
            @endif
            @if ($section['subtitle'])
                <span>{{ $section['subtitle'] }}</span>
            @endif
        </div>
        <div id="artikelWrapper" class="row mb-2 mt-4 px-2">
            @foreach ($posts as $post)
                @include('store.partials.post-card', ['post' => $post])
            @endforeach
        </div>
        <div class="px-2"><a class="btn my-btn-primary" href="{{ route('store.posts.index') }}">Semua Artikel</a></div>
    </section>
@endif
