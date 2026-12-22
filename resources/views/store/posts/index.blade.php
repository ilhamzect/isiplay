@extends('store.layouts.app')

@section('title', 'Artikel')
@section('description', 'Artikel terbaru dan berita game dari '.setting('store.name', config('app.name')).'.')

@section('legacy')
<div class="container mt-4 mb-5">
    <div class="row mb-4">
        <h5><strong>Artikel Terbaru &amp; Berita Game</strong></h5>
        <span>Tetap terhubung dengan dunia game! Jelajahi panduan lengkap untuk meningkatkan pengalaman bermain, serta berita terbaru tentang promo, update top-up, dan komunitas gamer.</span>
    </div>
    @if ($posts->isEmpty())
        <div class="text-center py-5">
            <img src="{{ asset('assets/store/legacy/img/empty.png') }}" alt="" style="width: 50px;">
            <h6 class="mt-4">Belum ada artikel.</h6>
        </div>
    @else
        <div class="row">
            @foreach ($posts as $post)
                @include('store.partials.post-card', ['post' => $post])
            @endforeach
        </div>
        @include('store.partials.pager', ['paginator' => $posts])
    @endif
</div>
@endsection
