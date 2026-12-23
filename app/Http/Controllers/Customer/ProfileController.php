<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ProfileUpdateRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('customer.profile.edit', ['user' => $request->user()]);
    }

    public function update(ProfileUpdateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $user->fill(\Illuminate\Support\Arr::only($data, ['name', 'phone']));
        // Not mass-assignable on purpose: it is a consent flag. A missing checkbox means "no".
        $user->forceFill(['sms_opt_in' => $request->boolean('sms_opt_in')])->save();

        $audit->log('profile.updated', $user, ['fields' => ['name', 'phone', 'sms_opt_in'], 'sms_opt_in' => $user->sms_opt_in], $user);

        return back()->with('success', 'Profile updated.');
    }
}
