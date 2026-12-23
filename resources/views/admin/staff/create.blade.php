@extends('layouts.admin')

@section('title', 'Add staff member')
@section('heading', 'Add staff member')

@section('content')
    <div class="row">
        <div class="col-12 col-lg-8 col-xl-6">
            <form method="POST" action="{{ route('admin.staff.store') }}" class="bc-card p-3 p-md-4" autocomplete="off">
                @csrf

                <x-field name="name" label="Full name" :required="true" maxlength="120" />
                <x-field name="email" label="Email" type="email" :required="true" maxlength="255" autocomplete="off" />
                <x-field name="username" label="Username" :required="true" maxlength="40" autocomplete="off"
                         help="3-40 characters: letters, digits, dot, dash or underscore." />
                <x-field name="phone" label="Phone (optional)" type="tel" maxlength="30" autocomplete="off" />

                <div class="mb-3">
                    <label for="f-role" class="form-label required">Role</label>
                    <select id="f-role" name="role" class="form-select @error('role') is-invalid @enderror" required>
                        <option value="staff" @selected(old('role', 'staff') === 'staff')>Staff (only the modules ticked below)</option>
                        <option value="admin" @selected(old('role') === 'admin')>Admin (all modules except settings and staff)</option>
                    </select>
                    @error('role')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="form-text">The ticked modules apply to the Staff role. Admins always get every module except settings and staff.</div>
                </div>

                <fieldset class="mb-3">
                    <legend class="form-label fs-6">Modules for staff</legend>
                    @include('admin.staff._presets')
                    <div class="row">
                        @foreach ($permissions as $permission)
                            <div class="col-6 col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission }}" id="perm-{{ $permission }}"
                                        @checked(in_array($permission, old('permissions', []), true))>
                                    <label class="form-check-label" for="perm-{{ $permission }}">{{ \App\Models\User::permissionLabel($permission) }}</label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @error('permissions.*')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </fieldset>

                <x-field name="password" label="Temporary password" type="password" :required="true" maxlength="64" autocomplete="new-password"
                         help="At least 12 characters with upper and lower case letters and numbers. The person must change it at first sign-in." />
                <x-field name="password_confirmation" label="Confirm temporary password" type="password" :required="true" maxlength="64" autocomplete="new-password" />

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Create account</button>
                    <a href="{{ route('admin.staff.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
@endsection
