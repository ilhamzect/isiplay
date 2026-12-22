@extends('store.layouts.app')

@section('hero')
    <div class="legacy-background">
        <div class="legacy-slider">
            <div id="legacy-slider" class="carousel">
                @foreach ($sliders as $slide)
                    <div>
                        @if ($slide['url'])
                            <a href="{{ $slide['url'] }}"><img src="{{ $slide['image'] }}" alt=""></a>
                        @else
                            <img src="{{ $slide['image'] }}" alt="">
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection

@section('legacy')
<div class="container-fluid px-0 store-landing @if ($sliders === []) store-landing-noslider @endif">
    <div class="container">
        @foreach ($sections as $section)
            @include(\App\Support\HomeSections::view($section['type']), ['section' => $section])
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        if ($('#filterGame').length) {
            $('#filterGame').slick({ dots: false, infinite: false, arrows: false, speed: 300, slidesToShow: 2, centerMode: false, variableWidth: true });
        }

        var slider = $('#legacy-slider');
        if (slider.children().length > 1) {
            slider.slick({
                slidesToShow: 1, dots: false, arrows: false, centerMode: true, centerPadding: '150px',
                autoplay: true, infinite: true, autoplaySpeed: 2000, speed: 300,
                responsive: [
                    { breakpoint: 1200, settings: { centerPadding: '100px' } },
                    { breakpoint: 992, settings: { centerPadding: '50px' } },
                    { breakpoint: 768, settings: { centerPadding: '0px' } },
                ],
            });
        } else if (slider.children().length === 1) {
            slider.slick({ slidesToShow: 1, dots: false, arrows: false, autoplay: false, infinite: false });
        }

        if (window.innerWidth <= 768 && $('#trending').children().length > 1) {
            $('#trending').slick({
                arrows: false, dots: false, infinite: true, speed: 300, slidesToShow: 2, centerMode: true,
                variableWidth: true, autoplay: true, autoplaySpeed: 1000, centerPadding: '50px',
            });
        }
    });

    function showMoreGames() {
        $('.itemMore').removeClass('itemMore');
        $('.showmoreBtn').remove();
        filterGame($('.filterBtn.active').attr('id') ? $('.filterBtn.active').attr('id').replace('filter_', '') : 'all');
    }

    function filterGame(type) {
        $('.filterBtn').removeClass('active');
        $('#filter_' + type).addClass('active');
        if (type !== 'all' && $('.showmoreBtn').length) { showMoreGames(); return; }
        $('#gameList .itemCard').not('.itemMore').each(function () {
            $(this).toggle(type === 'all' || $(this).hasClass(type + 'Item'));
        });
    }
</script>
@endpush
