<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RolePresets;
use Tests\TestCase;

class RolePresetPagesTest extends TestCase
{
    public function test_staff_pages_show_the_presets_to_the_owner(): void
    {
        $this->actingAs($this->owner())->get(route('admin.staff.create'))->assertOk()
            ->assertSee('Senior Merchant')->assertSee('QC Inspector')->assertSee('Accountant')->assertSee('data-permission-preset', false);
        $member = $this->staff(['orders']);
        $this->actingAs($this->owner())->get(route('admin.staff.show', $member))->assertOk()->assertSee('Commercial Manager');
    }

    public function test_a_preset_saves_as_plain_permissions(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->post(route('admin.staff.store'), [
            'role' => 'staff', 'name' => 'Acct One', 'email' => 'acct@example.test', 'username' => 'acct-one',
            'password' => 'Temp-Password-123', 'password_confirmation' => 'Temp-Password-123', 'phone' => '',
            'permissions' => RolePresets::permissions('accountant'),
        ])->assertSessionHasNoErrors();

        $user = User::query()->where('username', 'acct-one')->firstOrFail();
        $this->assertEqualsCanonicalizing(RolePresets::permissions('accountant'), $user->permissions->pluck('permission')->all());
        $this->assertTrue($user->hasPermission('accounts'));
        $this->assertFalse($user->hasPermission('merchandising'));
    }
}
