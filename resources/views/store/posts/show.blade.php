@extends('store.layouts.app')

@section('title', $post->title)
@section('description', $post->summary(150))

@section('og_type', 'article')
@if ($post->image)
    @section('og_image', upload_url($post->image))
@endif

@section('legacy')
<div class="container mt-4 mb-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <a href="{{ route('store.posts.index') }}" style="font-size:13px"><i class="uil uil-arrow-left"></i> Artikel</a>
            @if ($post->category)
                <div class="card-post-isiplay mt-3" style="background:none !important"><div class="cp-category" style="padding:0"><span>{{ $post->category }}</span></div></div>
            @endif
            <h3 class="text-white mt-2 mb-2">{{ $post->title }}</h3>
            <p style="font-size:13px">{{ $post->published_at->translatedFormat('d F Y') }}</p>
            @if ($post->image)
                <img src="{{ upload_url($post->image) }}" alt="" style="width:100%;border-radius:.75rem;margin-bottom:1.25rem">
            @endif
            <div class="card account-card"><div class="card-body store-prose">{!! $post->html() !!}</div></div>
        </div>
    </div>

    @if ($others->isNotEmpty())
        <div class="row mt-5 mb-2"><h5><strong>Artikel Lainnya</strong></h5></div>
        <div class="row">
            @foreach ($others as $other)
                @include('store.partials.post-card', ['post' => $other])
            @endforeach
        </div>
    @endif
</div>
@endsection
