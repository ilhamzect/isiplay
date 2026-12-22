{{-- Article card of the legacy theme. --}}
<div class="col-md-4 col-12 mb-4">
    <div class="card-post card-post-isiplay h-100">
        <a href="{{ route('store.posts.show', $post->slug) }}" class="card-post-body">
            <div class="cp-img">
                <img src="{{ $post->image ? upload_url($post->image) : asset('assets/store/legacy/img/bgs.png') }}" alt="" loading="lazy" style="width:100%;">
            </div>
            @if ($post->category)
                <div class="cp-category mt-2"><span>{{ $post->category }}</span></div>
            @endif
            <div class="cp-title mt-2 mb-4">
                <h5><strong>{{ $post->title }}</strong></h5>
                <p class="mb-0">{{ $post->summary(90) }}</p>
            </div>
        </a>
    </div>
</div>
