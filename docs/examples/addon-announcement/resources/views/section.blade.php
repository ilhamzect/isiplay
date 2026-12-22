@if ($section['title'])
    <div class="mt-4 mb-2 px-3 py-2 rounded" style="background: var(--background-button); color: var(--button-color-text)">
        @if ($section['url'])
            <a href="{{ $section['url'] }}" style="color: inherit">{{ $section['title'] }} →</a>
        @else
            {{ $section['title'] }}
        @endif
    </div>
@endif
