@extends('admin.layouts.app')

@section('title', 'Tema')

@section('content')
    <div class="page-head">
        <div>
            <h1>Tema</h1>
            <p>Tema mengatur tampilan seluruh toko. Warna, slider, dan isi beranda tetap diatur di <a href="{{ route('admin.theme.edit') }}">Tampilan Toko</a> dan <a href="{{ route('admin.home.edit') }}">Beranda</a>.</p>
        </div>
        <a class="btn" href="{{ route('home') }}" target="_blank" rel="noopener">Lihat Toko</a>
    </div>

    @include('admin.partials.flash')

    <div class="pkg-grid">
        @foreach ($themes as $theme)
            <div @class(['card', 'pkg-card', 'is-active' => $theme->slug === $active])>
                <div class="pkg-shot">
                    @if ($theme->screenshot && ! $theme->builtIn)
                        <img src="{{ $manager->asset($theme->screenshot, $theme) }}" alt="" loading="lazy">
                    @elseif ($theme->builtIn)
                        <img src="{{ asset('assets/store/legacy/img/bgs.png') }}" alt="" loading="lazy">
                    @else
                        <span>{{ lucide('paintbrush') }}</span>
                    @endif
                </div>
                <div class="card-pad">
                    <div class="pkg-title">
                        <strong>{{ $theme->name }}</strong>
                        <span class="badge">{{ $theme->version }}</span>
                        @if ($theme->slug === $active)<span class="badge badge-success">Aktif</span>@endif
                        @if ($theme->shipped())<span class="badge">Bawaan</span>@endif
                    </div>
                    @if ($theme->author)
                        <div class="muted pkg-meta">oleh {{ $theme->author }}@if ($theme->url) · <a href="{{ $theme->url }}" target="_blank" rel="noopener nofollow">situs</a>@endif</div>
                    @endif
                    @if ($theme->description)<p class="pkg-desc">{{ $theme->description }}</p>@endif
                    @unless ($theme->builtIn)
                        <div class="muted pkg-meta">{{ $theme->overrides() }} tampilan diganti · {{ count($theme->styles) }} CSS @if ($theme->colors) · membawa warna sendiri @endif</div>
                    @endunless
                    @unless ($theme->compatible())
                        <div class="error">Butuh Isiplay {{ $theme->requires }} atau lebih baru.</div>
                    @endunless

                    <div class="pkg-actions">
                        @if ($theme->slug !== $active && $theme->compatible())
                            <form method="post" action="{{ route('admin.themes.activate', $theme->slug) }}"
                                  @if ($theme->colors) onsubmit="return confirm('Tema ini membawa warna sendiri dan akan mengganti warna toko sekarang. Lanjutkan?')" @endif>
                                @csrf
                                <button class="btn btn-primary" type="submit">{{ lucide('check') }} Aktifkan</button>
                            </form>
                        @endif
                        @if (! $theme->shipped() && $theme->slug !== $active && auth()->user()->role === 'owner')
                            <form method="post" action="{{ route('admin.themes.destroy', $theme->slug) }}" onsubmit="return confirm('Hapus tema {{ addslashes($theme->name) }}? File-nya dihapus dari server.')">
                                @csrf @method('delete')
                                <button class="btn btn-danger" type="submit">{{ lucide('trash-2') }} Hapus</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if (auth()->user()->role === 'owner')
        @if ($uploads)
            @include('admin.partials.package-upload', [
                'action' => route('admin.themes.store'),
                'label' => 'Pasang tema dari file .zip',
                'warning' => 'Tema bisa menjalankan kode di server. Pasang hanya tema dari sumber yang kamu percaya. Mengunggah tema dengan nama yang sama akan memperbaruinya.',
            ])
        @else
            <p class="muted">Upload tema dimatikan di server. Salin folder tema ke <code>themes/</code> lewat file manager hosting.</p>
        @endif
    @endif
@endsection
