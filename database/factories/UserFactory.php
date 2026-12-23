<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 *
 * Default password for every factory user is "password" (tests only).
 * Factories bypass $fillable, so role and flags can be set here.
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'username' => 'user'.fake()->unique()->numerify('########'),
            // Valid Bangladeshi mobile format: 01[3-9] + 8 digits.
            'phone' => '01'.fake()->numberBetween(3, 9).fake()->numerify('########'),
            'password' => static::$password ??= Hash::make('password'),
            'role' => User::ROLE_CUSTOMER,
            'is_active' => true,
            'must_change_password' => false,
            'email_verified_at' => now(),
            'terms_accepted_at' => now(),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function ownerAdmin(): static
    {
        return $this->state(fn () => ['role' => User::ROLE_OWNER_ADMIN]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => User::ROLE_ADMIN]);
    }

    /**
     * @param  array<int, string>  $permissions  Module permissions to grant (see User::PERMISSIONS).
     */
    public function staff(array $permissions = []): static
    {
        return $this->state(fn () => ['role' => User::ROLE_STAFF])
            ->afterCreating(function (User $user) use ($permissions) {
                foreach ($permissions as $permission) {
                    UserPermission::create(['user_id' => $user->id, 'permission' => $permission]);
                }
            });
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn () => ['must_change_password' => true]);
    }
}
