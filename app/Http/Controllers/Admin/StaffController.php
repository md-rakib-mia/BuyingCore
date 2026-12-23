<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetStaffPasswordRequest;
use App\Http\Requests\Admin\StaffPermissionsRequest;
use App\Http\Requests\Admin\StaffRequest;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Services\UserAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Owner Admin only: the "staff" permission cannot be granted to anyone else. */
class StaffController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAnyStaff', User::class);

        return view('admin.staff.index', ['staff' => User::query()->privileged()->with('permissions')->orderBy('role')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        $this->authorize('createStaff', User::class);

        return view('admin.staff.create', ['permissions' => $this->assignable()]);
    }

    public function store(StaffRequest $request, UserAdminService $users): RedirectResponse
    {
        $user = $users->createPrivileged($request->validated(), $request->user());

        return redirect()->route('admin.staff.show', $user)->with('success', "{$user->name} was added. They must change the temporary password at first login.");
    }

    public function show(User $user): View
    {
        abort_unless($user->isPrivileged(), 404);
        $this->authorize('viewAnyStaff', User::class);

        return view('admin.staff.show', [
            'member' => $user->load('permissions'),
            'permissions' => $this->assignable(),
            'canManage' => request()->user()->can('manageStaff', $user),
        ]);
    }

    public function permissions(StaffPermissionsRequest $request, User $user, UserAdminService $users): RedirectResponse
    {
        $users->syncPermissions($user, $request->validated('permissions') ?? [], $request->user());

        return back()->with('success', 'Permissions updated.');
    }

    public function toggle(Request $request, User $user, UserAdminService $users): RedirectResponse
    {
        $this->authorize('manageStaff', $user);

        $users->setActive($user, ! $user->is_active, $request->user());

        return back()->with('success', $user->is_active ? 'Account activated.' : 'Account deactivated. Any open session ends on its next request.');
    }

    public function resetPassword(ResetStaffPasswordRequest $request, User $user, UserAdminService $users): RedirectResponse
    {
        $users->resetPassword($user, $request->validated('password'), $request->user());

        return back()->with('success', 'Temporary password set. Share it securely; the user must change it at next login.');
    }

    /** Owner Admin: remove a staff member's two-factor sign-in (lost phone). They set it up again at next sign-in. */
    public function resetTwoFactor(Request $request, User $user, TwoFactorService $twoFactor): RedirectResponse
    {
        $this->authorize('manageStaff', $user);

        $twoFactor->resetFor($user, $request->user());

        return back()->with('success', 'Two-factor sign-in was removed. They can set it up again after their next sign-in.');
    }

    /** @return array<int, string> */
    private function assignable(): array
    {
        return array_values(array_diff(User::PERMISSIONS, User::OWNER_ONLY_PERMISSIONS));
    }
}
