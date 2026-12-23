<?php

namespace App\Support;

use App\Models\User;

/**
 * Ready-made module sets for common jobs. A preset only pre-ticks the boxes on the staff form: what is saved is
 * the ordinary list of permissions, checked by UserAdminService as always. Editing the ticks afterwards is normal.
 * Presets never contain the owner-only modules (settings, staff).
 */
final class RolePresets
{
    public const PRESETS = [
        'senior_merchant' => [
            'label' => 'Senior Merchant',
            'permissions' => ['merchandising', 'orders', 'production', 'deliveries', 'customers', 'products', 'messages', 'reports', 'suppliers'],
        ],
        'junior_merchant' => [
            'label' => 'Junior Merchant',
            'permissions' => ['merchandising', 'orders', 'products', 'messages'],
        ],
        'commercial_manager' => [
            'label' => 'Commercial Manager',
            'permissions' => ['commercial', 'invoices', 'payments', 'orders', 'deliveries', 'reports'],
        ],
        'qc_inspector' => [
            'label' => 'QC Inspector',
            'permissions' => ['qc'],
        ],
        'accountant' => [
            'label' => 'Accountant',
            'permissions' => ['accounts', 'invoices', 'payments', 'reports'],
        ],
    ];

    /** @return array<int, string>|null */
    public static function permissions(string $key): ?array
    {
        return self::PRESETS[$key]['permissions'] ?? null;
    }

    /** Only the modules this deployment lets staff hold, in the order of User::PERMISSIONS. @return array<string, array{label: string, permissions: array<int, string>}> */
    public static function forForm(): array
    {
        $allowed = array_diff(User::PERMISSIONS, User::OWNER_ONLY_PERMISSIONS);

        return array_map(fn (array $p) => ['label' => $p['label'], 'permissions' => array_values(array_intersect($allowed, $p['permissions']))], self::PRESETS);
    }
}
