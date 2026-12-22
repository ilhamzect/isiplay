@if ($section['image'])
    <section class="home-section home-banner mt-4 mb-4 px-2">
        @if ($section['url'])
            <a href="{{ $section['url'] }}"><img src="{{ upload_url($section['image']) }}" alt="{{ $section['alt'] }}" loading="lazy"></a>
        @else
            <img src="{{ upload_url($section['image']) }}" alt="{{ $section['alt'] }}" loading="lazy">
        @endif
    </section>
@endif
