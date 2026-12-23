<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\RolePresets;
use PHPUnit\Framework\TestCase;

class RolePresetsTest extends TestCase
{
    public function test_every_preset_uses_only_known_staff_modules(): void
    {
        $this->assertCount(5, RolePresets::PRESETS);
        foreach (RolePresets::PRESETS as $key => $preset) {
            $this->assertNotEmpty($preset['permissions'], $key);
            $this->assertSame(array_values(array_unique($preset['permissions'])), $preset['permissions'], "{$key} has duplicates");
            foreach ($preset['permissions'] as $p) {
                $this->assertContains($p, User::PERMISSIONS, "{$key}: unknown module {$p}");
                $this->assertNotContains($p, User::OWNER_ONLY_PERMISSIONS, "{$key}: owner-only module {$p}");
            }
        }
    }

    public function test_the_jobs_get_the_modules_they_need_and_not_the_money_or_admin_ones_they_do_not(): void
    {
        $this->assertSame(['qc'], RolePresets::permissions('qc_inspector'));
        $this->assertContains('accounts', RolePresets::permissions('accountant'));
        $this->assertNotContains('merchandising', RolePresets::permissions('accountant'));
        $this->assertContains('commercial', RolePresets::permissions('commercial_manager'));
        $this->assertNotContains('payments', RolePresets::permissions('junior_merchant'));
        $this->assertNotContains('audit_logs', array_merge(...array_column(RolePresets::PRESETS, 'permissions')));
        $this->assertNull(RolePresets::permissions('nobody'));
    }
}
