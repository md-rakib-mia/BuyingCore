@extends('layouts.admin')

@section('title', $member->name)
@section('heading', $member->name)

@section('content')
    <div class="mb-3"><a href="{{ route('admin.staff.index') }}" class="btn btn-outline-secondary btn-sm">&larr; All staff</a></div>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <div class="bc-card">
                <div class="card-header-bc">Account</div>
                <dl class="row mb-0 p-3 small">
                    <dt class="col-5 text-muted fw-normal">Role</dt>
                    <dd class="col-7">{{ ucwords(str_replace('_', ' ', $member->role)) }}</dd>
                    <dt class="col-5 text-muted fw-normal">Two-factor</dt>
                    <dd class="col-7">{{ $member->hasTwoFactor() ? 'On' : 'Off' }}</dd>
                    <dt class="col-5 text-muted fw-normal">Email</dt>
                    <dd class="col-7 text-break">{{ $member->email }}</dd>
                    <dt class="col-5 text-muted fw-normal">Username</dt>
                    <dd class="col-7">{{ $member->username }}</dd>
                    <dt class="col-5 text-muted fw-normal">Status</dt>
                    <dd class="col-7">
                        @if ($member->is_active)
                            <span class="badge text-bg-success">Active</span>
                        @else
                            <span class="badge text-bg-secondary">Deactivated</span>
                        @endif
                        @if ($member->must_change_password)
                            <span class="badge text-bg-warning text-dark">Must change password</span>
                        @endif
                    </dd>
                    <dt class="col-5 text-muted fw-normal">Last sign-in</dt>
                    <dd class="col-7">{{ $member->last_login_at?->format('d M Y, h:i A') ?? 'Never' }}</dd>
                    <dt class="col-5 text-muted fw-normal">Created</dt>
                    <dd class="col-7 mb-0">{{ $member->created_at?->format('d M Y') }}</dd>
                </dl>

                @if ($canManage)
                    <div class="p-3 border-top">
                        @if ($member->hasTwoFactor())
                            <form method="POST" action="{{ route('admin.staff.reset-two-factor', $member) }}" class="mb-2">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-warning" data-confirm="Remove this person's two-factor sign-in (for example, a lost phone)? They will set it up again after their next sign-in.">Reset two-factor sign-in</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('admin.staff.toggle', $member) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm {{ $member->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                    data-confirm="{{ $member->is_active ? 'Deactivate this account? They will be signed out on their next request.' : 'Activate this account?' }}">
                                {{ $member->is_active ? 'Deactivate account' : 'Activate account' }}
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="bc-card mb-3">
                <div class="card-header-bc">Module permissions</div>
                <div class="p-3">
                    @if ($member->isAdmin())
                        <p class="mb-0 text-muted">Admins can use every module except settings and staff management. Permissions are not edited per module for this role.</p>
                    @elseif ($canManage)
                        <form method="POST" action="{{ route('admin.staff.permissions', $member) }}">
                            @csrf
                            @method('PUT')
                            @php($granted = $member->permissions->pluck('permission')->all())
                            @include('admin.staff._presets')
                            <div class="row">
                                @foreach ($permissions as $permission)
                                    <div class="col-6 col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission }}" id="perm-{{ $permission }}"
                                                @checked(in_array($permission, old('permissions', $granted), true))>
                                            <label class="form-check-label" for="perm-{{ $permission }}">{{ \App\Models\User::permissionLabel($permission) }}</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm mt-3">Save permissions</button>
                        </form>
                    @else
                        <p class="mb-0 text-muted">{{ $member->permissions->pluck('permission')->map(fn ($p) => \App\Models\User::permissionLabel($p))->implode(', ') ?: 'No modules granted.' }}</p>
                    @endif
                </div>
            </div>

            @if ($canManage)
                <div class="bc-card">
                    <div class="card-header-bc">Reset password</div>
                    <form method="POST" action="{{ route('admin.staff.reset-password', $member) }}" class="p-3" autocomplete="off">
                        @csrf
                        <p class="small text-muted">Sets a temporary password and ends their other sessions. They must change it at next sign-in. Share it securely, not by email or chat.</p>
                        <x-field name="password" label="Temporary password" type="password" :required="true" maxlength="64" autocomplete="new-password"
                                 help="At least 12 characters with upper and lower case letters and numbers." />
                        <x-field name="password_confirmation" label="Confirm temporary password" type="password" :required="true" maxlength="64" autocomplete="new-password" />
                        <button type="submit" class="btn btn-outline-primary btn-sm" data-confirm="Set a new temporary password for {{ $member->name }}?">Set temporary password</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endsection
