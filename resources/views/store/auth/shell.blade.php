{{-- Centered card of the legacy login / register pages. --}}
@extends('store.layouts.app')

@section('legacy')
<div class="login-wrap container">
    <div class="row justify-content-center align-items-center" style="min-height:75vh;">
        <div class="col-md-5 col-lg-4">
            <div class="card card-login account-card my-5">
                <div class="card-body px-4 py-4">
                    <div class="mb-4">
                        @if (setting('store.logo'))
                            <img src="{{ upload_url(setting('store.logo')) }}" alt="{{ setting('store.name', config('app.name')) }}" style="width:100px;">
                        @else
                            <span class="store-brand-text">{{ setting('store.name', config('app.name')) }}</span>
                        @endif
                    </div>
                    <h4 class="mb-3" style="font-weight:400;">@yield('heading')</h4>
                    @if (session('ok'))<div class="alert alert-success infoUsername mb-3" role="alert" style="height:auto">{{ session('ok') }}</div>@endif
                    @if ($errors->any())<div class="alert alert-danger infoUsername mb-3" role="alert" style="height:auto">{{ $errors->first() }}</div>@endif
                    @yield('form')
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
