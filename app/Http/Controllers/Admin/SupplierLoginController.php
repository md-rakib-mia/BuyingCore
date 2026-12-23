<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierPortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SupplierLoginController extends Controller
{
    public function store(Request $request, Supplier $supplier, SupplierPortalService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $service->createLogin($supplier, $data, $request->user());

        return back()->with('success', 'Portal login created. Give the supplier the temporary password; they must change it at first sign-in.');
    }

    public function toggle(Request $request, Supplier $supplier, int $login, SupplierPortalService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);

        $user = User::query()->where('role', User::ROLE_SUPPLIER)->where('supplier_id', $supplier->id)->findOrFail($login);
        $service->setLoginActive($supplier, $user, ! $user->is_active, $request->user());

        return back()->with('success', $user->is_active ? 'Login activated.' : 'Login deactivated. It is signed out on its next request.');
    }
}
