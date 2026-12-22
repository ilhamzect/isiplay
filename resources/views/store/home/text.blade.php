@if ($section['title'] || $section['body'])
    <section class="home-section home-text mt-5 mb-4 px-2 @if ($section['align'] === 'center') text-center @endif">
        @if ($section['title'])
            <h5 class="text-white"><strong>{{ $section['title'] }}</strong></h5>
        @endif
        @if ($section['body'])
            <div class="home-text-body">{!! \Illuminate\Support\Str::markdown($section['body'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
        @endif
    </section>
@endif
