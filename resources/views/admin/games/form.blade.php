@extends('admin.layouts.app')

@section('title', 'Buat Layanan Sendiri')

@section('content')
    <div class="page-head">
        <div><h1><a class="back" href="{{ route('admin.games.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> Buat Layanan Sendiri</h1></div>
    </div>

    @include('admin.partials.flash')

    <form method="post" action="{{ route('admin.games.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="card card-pad" style="margin-bottom:16px">
            <div class="detail-grid">
                <label class="upload-box upload-poster" id="poster"><span>Poster</span><input type="file" name="image" accept="image/*"></label>
                <div>
                    <div class="field"><label for="name">Title</label><input class="input" id="name" name="name" value="{{ old('name') }}" required maxlength="150"></div>
                    <div class="field" style="max-width:260px"><label for="type">Tipe</label>
                        <select class="input" id="type" name="type">
                            @foreach ($types as $type => $label)
                                <option value="{{ $type }}" @selected(old('type', $game->type) === $type)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field"><label for="description">Description</label><textarea class="input" id="description" name="description">{{ old('description') }}</textarea></div>
                    <div class="field"><label for="instructions">Payment Instruction</label><textarea class="input" id="instructions" name="instructions">{{ old('instructions') }}</textarea></div>
                </div>
            </div>
        </div>

        <div class="card card-pad" style="margin-bottom:16px">
            <h3 style="margin-bottom:14px">Form</h3>
            @include('admin.games.partials-fields')
        </div>

        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>

    <script>
        document.querySelector('#poster input').addEventListener('change', e => {
            const f = e.target.files[0];
            if (f) { const box = document.getElementById('poster'); box.style.backgroundImage = `url(${URL.createObjectURL(f)})`; box.querySelector('span').hidden = true; }
        });
    </script>
@endsection
