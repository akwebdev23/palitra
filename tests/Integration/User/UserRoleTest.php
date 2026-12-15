<?php

namespace Tests\Integration\User;

use App\Domain\User\Enums\UserRole;
use App\Domain\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_user_defaults_to_client_role(): void
    {
        $user = User::factory()->create();
        $user->refresh();
        $this->assertSame(UserRole::Client->value, $user->getRawOriginal('role'));
    }

    public function test_client_role_is_cast_to_enum(): void
    {
        $user = User::factory()->create();
        $user->refresh();
        $this->assertSame(UserRole::Client, $user->role);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => UserRole::Client->value,
        ]);
    }

    public function test_admin_role_is_cast_to_enum(): void
    {
        $user = User::factory()->create(['role' => UserRole::Admin->value]);
        $user->refresh();
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => UserRole::Admin->value,
        ]);
    }
}
