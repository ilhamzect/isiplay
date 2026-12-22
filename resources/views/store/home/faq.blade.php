@if ($section['items'] !== [])
    <section class="home-section home-faq mt-5 mb-4 px-2">
        @if ($section['title'])
            <h5 class="mb-3 text-white"><strong>{{ $section['title'] }}</strong></h5>
        @endif
        @foreach ($section['items'] as $item)
            <details class="home-faq-item">
                <summary>{{ $item['q'] }}</summary>
                @if ($item['a'] !== '')
                    <div class="home-faq-answer">{!! nl2br(e($item['a'])) !!}</div>
                @endif
            </details>
        @endforeach
    </section>
@endif
