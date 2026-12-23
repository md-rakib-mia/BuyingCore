@extends('layouts.admin')

@section('title', 'Staff')
@section('heading', 'Staff and admins')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">Only the Owner Admin can add accounts and change permissions.</p>
        @can('createStaff', \App\Models\User::class)
            <a href="{{ route('admin.staff.create') }}" class="btn btn-primary btn-sm">Add staff member</a>
        @endcan
    </div>

    <div class="bc-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Role</th>
                        <th>Email</th>
                        <th>Permissions</th>
                        <th>Last sign-in</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($staff as $member)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $member->name }}</div>
                            <div class="small text-muted">{{ $member->username }}</div>
                        </td>
                        <td>{{ ucwords(str_replace('_', ' ', $member->role)) }}</td>
                        <td>{{ $member->email }}</td>
                        <td class="small">
                            @if ($member->isOwnerAdmin())
                                Everything
                            @elseif ($member->isAdmin())
                                All except settings and staff
                            @else
                                {{ $member->permissions->count() }} of {{ count(array_diff(\App\Models\User::PERMISSIONS, \App\Models\User::OWNER_ONLY_PERMISSIONS)) }} modules
                            @endif
                        </td>
                        <td class="small text-nowrap">{{ $member->last_login_at?->format('d M Y, h:i A') ?? 'Never' }}</td>
                        <td>
                            @if ($member->is_active)
                                <span class="badge text-bg-success">Active</span>
                            @else
                                <span class="badge text-bg-secondary">Deactivated</span>
                            @endif
                        </td>
                        <td class="text-end"><a href="{{ route('admin.staff.show', $member) }}" class="btn btn-outline-primary btn-sm">Open</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
