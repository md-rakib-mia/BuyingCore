<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    private const KEYS = [
        'company_name',
        'company_address',
        'company_phone',
        'company_email',
        'invoice_footer',
        'default_moq',
        'invoice_due_days',
        'two_factor_required',
    ];

    public function edit(): View
    {
        $this->authorize('manage-settings');

        $values = [];

        foreach (self::KEYS as $key) {
            $values[$key] = match ($key) {
                'default_moq' => Setting::get($key, config('buyingcore.default_moq')),
                'two_factor_required' => Setting::twoFactorRequired(),
                default => Setting::get($key, ''),
            };
        }

        return view('admin.settings.edit', ['values' => $values]);
    }

    public function update(SettingsRequest $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();

        if (array_key_exists('two_factor_required', $data)) {
            $data['two_factor_required'] = $request->boolean('two_factor_required') ? '1' : '0';
        }

        foreach (self::KEYS as $key) {
            if ($key === 'two_factor_required' && ! array_key_exists($key, $data)) {
                continue;
            }

            Setting::put($key, $data[$key] ?? null);
        }

        $audit->log('settings.updated', null, [
            'keys' => self::KEYS,
            'default_moq' => (int) $data['default_moq'],
            'two_factor_required' => Setting::twoFactorRequired(),
        ], $request->user());

        return back()->with('success', 'Settings saved.');
    }
}
