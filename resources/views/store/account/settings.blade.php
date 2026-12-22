@extends('store.account.shell')

@section('title', 'Pengaturan')

@section('member')
    <div class="card account-card">
        <div class="card-body">
            <h5><strong>Change Profile</strong></h5>
            <div class="row mt-4">
                <div class="col-md-6 col-12">
                    <form method="post" action="{{ route('store.profile') }}">
                        @csrf @method('put')
                        <div class="mb-2">
                            <label class="form-label" for="p-name">Full Name</label>
                            <input type="text" class="form-control" id="p-name" name="name" value="{{ old('name', $customer->name) }}" required autocomplete="name">
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="p-email">Email</label>
                            <input type="email" class="form-control" id="p-email" value="{{ $customer->email }}" disabled>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="p-phone">Phone Number</label>
                            <input type="tel" class="form-control" id="p-phone" name="phone" value="{{ old('phone', $customer->phone) }}" required autocomplete="tel">
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="p-current">Current Password</label>
                            <input type="password" class="form-control" id="p-current" name="current_password" autocomplete="current-password">
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="p-new">New Password</label>
                            <input type="password" class="form-control" id="p-new" name="password" minlength="8" autocomplete="new-password">
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="p-confirm">Confirm Password</label>
                            <input type="password" class="form-control" id="p-confirm" name="password_confirmation" autocomplete="new-password">
                        </div>
                        <div class="mt-4"><button type="submit" class="btn my-btn-primary">Update</button></div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
