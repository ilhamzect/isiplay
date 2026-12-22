@extends('admin.layouts.app')

@section('title', 'Import Katalog')

@section('content')
    <div class="page-head">
        <h1><a class="back" href="{{ route('admin.integrations.edit', ['distributor', $provider]) }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> Import Katalog</h1>
    </div>
    @include('admin.partials.flash')

    @if ($error)
        <div class="alert alert-error">Gagal mengambil daftar game: {{ $error }}</div>
    @elseif ($games === [])
        <div class="card empty">Distributor tidak mengembalikan game apa pun.</div>
    @else
        <form method="post" action="{{ route('admin.integrations.import', $provider) }}" class="card card-pad">
            @csrf
            <div class="field">
                <label class="check"><input type="checkbox" name="all" value="1"> Import semua game ({{ count($games) }})</label>
            </div>
            <div class="check-grid">
                @foreach ($games as $game)
                    <label class="check"><input type="checkbox" name="games[]" value="{{ $game }}"> {{ $game }}</label>
                @endforeach
            </div>
            <button class="btn btn-primary" type="submit" style="margin-top:16px">Import</button>
        </form>
    @endif
@endsection
