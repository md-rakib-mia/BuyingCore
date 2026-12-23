@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-7 col-xl-6">
            <h1 class="h3 mb-3">My profile</h1>

            <div class="bc-card mb-4">
                <div class="card-header-bc">Account details</div>
                <form method="POST" action="{{ route('customer.profile.update') }}" class="p-3">
                    @csrf
                    @method('PUT')

                    <x-field name="name" label="Full name" :value="$user->name" :required="true" maxlength="120" autocomplete="name" />

                    <div class="mb-3">
                        <label for="profile-email" class="form-label">Email</label>
                        <input id="profile-email" type="email" class="form-control" value="{{ $user->email }}" readonly disabled>
                        <div class="form-text">Your email address cannot be changed here. Contact us if it needs updating.</div>
                    </div>

                    <x-field name="phone" label="Mobile number" type="tel" :value="$user->phone" :required="true" maxlength="30" autocomplete="tel" help="Bangladeshi mobile number, for example 01712345678." />

                    @if (config('sms.driver'))
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="sms_opt_in" value="1" id="sms_opt_in" @checked(old('sms_opt_in', $user->sms_opt_in))>
                            <label class="form-check-label" for="sms_opt_in">Send me SMS updates about my orders and invoices</label>
                            <div class="form-text">Short messages to the mobile number above. Untick to stop them at any time.</div>
                        </div>
                    @endif

                    <button type="submit" class="btn btn-primary">Save changes</button>
                </form>
            </div>

            <div class="bc-card">
                <div class="card-header-bc">Password</div>
                <div class="p-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                    <span class="text-muted">Change the password you use to sign in.</span>
                    <a href="{{ route('password.force') }}" class="btn btn-outline-primary">Change password</a>
                </div>
            </div>
        </div>
    </div>
@endsection
