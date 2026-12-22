@extends('store.layouts.app')

@section('title', $page->title)
@section('description', $page->meta_description ?: \Illuminate\Support\Str::limit(strip_tags($page->html()), 150))

@section('legacy')
<div class="container mt-4 mb-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <h4 class="text-white mb-3">{{ $page->title }}</h4>
            <div class="card account-card"><div class="card-body store-prose">{!! $page->html() !!}</div></div>
        </div>
    </div>
</div>
@endsection
