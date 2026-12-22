{{--
    Replaces resources/views/store/home/text.blade.php while this theme is active.
    Any storefront view can be replaced the same way: same path below views/.
    Escape everything with {{ }}; Markdown goes through Str::markdown with html_input=escape.
--}}
@if ($section['title'] || $section['body'])
    <section class="home-section home-text starter-text mt-5 mb-4 @if ($section['align'] === 'center') text-center @endif">
        @if ($section['title'])
            <h4 class="text-white"><strong>{{ $section['title'] }}</strong></h4>
        @endif
        @if ($section['body'])
            <div class="home-text-body">{!! \Illuminate\Support\Str::markdown($section['body'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
        @endif
    </section>
@endif
