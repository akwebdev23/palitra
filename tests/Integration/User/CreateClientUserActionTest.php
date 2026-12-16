<?php

namespace Tests\Integration\User;

use App\Domain\User\Actions\CreateClientUserAction;
use App\Domain\User\DTO\CreateClientUserData;
use App\Domain\User\Enums\UserRole;
use App\Domain\User\Exceptions\EmailAlreadyExistsException;
use App\Domain\User\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateClientUserActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_action_assigns_the_client_role(): void
    {
        $data = new CreateClientUserData('Test user', 'test@example.com', 'password123!');

        $user = $this->app->make(CreateClientUserAction::class)->handle($data);

        $this->assertSame(UserRole::Client, $user->role);
        $this->assertSame(UserRole::Client, $user->refresh()->role);
    }

    public function test_duplicate_insert_preserves_the_original_user_and_reports_the_db_conflict(): void
    {
        $action = $this->app->make(CreateClientUserAction::class);
        $first = new CreateClientUserData('Test user', 'test@example.com', 'password123!');
        $second = new CreateClientUserData('Test user 2', 'test@example.com', 'different123!');

        $original = $action->handle($first);

        $this->assertThrows(
            fn () => $action->handle($second),
            fn (EmailAlreadyExistsException $exception) => $exception->getPrevious() instanceof UniqueConstraintViolationException,
        );
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['id' => $original->id, 'name' => 'Test user']);
    }

    public function test_primary_key_conflict_is_not_reported_as_a_duplicate_email(): void
    {
        $existing = User::factory()->create(['email' => 'existing@example.com']);
        User::creating(static function (User $user) use ($existing): void {
            $user->id = $existing->id;
        });
        $action = $this->app->make(CreateClientUserAction::class);
        $data = new CreateClientUserData('Test user', 'test@example.com', 'password123!');

        $this->assertThrows(fn () => $action->handle($data), UniqueConstraintViolationException::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['id' => $existing->id, 'email' => 'existing@example.com']);
    }
}
