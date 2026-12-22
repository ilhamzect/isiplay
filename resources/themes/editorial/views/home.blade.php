{{-- Editorial homepage: the slider is the hero, then the sections from the section builder. --}}
@extends('store.layouts.app')

@section('hero')
    @if ($sliders !== [])
        <section class="ed-wrap ed-slider" aria-label="Promo">
            <div id="ed-slider">
                @foreach ($sliders as $slide)
                    <div class="ed-slide">
                        @if ($slide['url'])
                            <a href="{{ $slide['url'] }}"><img src="{{ $slide['image'] }}" alt="" @unless ($loop->first) loading="lazy" @endunless></a>
                        @else
                            <img src="{{ $slide['image'] }}" alt="" @unless ($loop->first) loading="lazy" @endunless>
                        @endif
                    </div>
                @endforeach
            </div>
            @if (count($sliders) > 1)
                <button type="button" class="ed-slider-btn ed-slider-prev" aria-label="Slide sebelumnya">←</button>
                <button type="button" class="ed-slider-btn ed-slider-next" aria-label="Slide berikutnya">→</button>
            @endif
        </section>
    @endif
@endsection

@section('legacy')
<div class="ed-wrap ed-home">
    @foreach ($sections as $section)
        @include(\App\Support\HomeSections::view($section['type']), ['section' => $section])
    @endforeach
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        var slider = $('#ed-slider');
        if (slider.children().length > 1) {
            slider.slick({
                slidesToShow: 1, arrows: true, dots: true, autoplay: true, autoplaySpeed: 4000, speed: 350, infinite: true,
                prevArrow: $('.ed-slider-prev'), nextArrow: $('.ed-slider-next'),
            });
        }
    });

    function showMoreGames() {
        $('.itemMore').removeClass('itemMore').show();
        $('.ed-more').remove();
        var active = $('.ed-filter.is-active').data('type') || 'all';
        filterGame(active);
    }

    function filterGame(type) {
        $('.ed-filter').removeClass('is-active').attr('aria-pressed', 'false');
        $('.ed-filter[data-type="' + type + '"]').addClass('is-active').attr('aria-pressed', 'true');
        if (type !== 'all' && $('.ed-more').length) { showMoreGames(); return; }
        $('#gameList .itemCard').not('.itemMore').each(function () {
            $(this).toggle(type === 'all' || $(this).hasClass(type + 'Item'));
        });
    }
</script>
@endpush
