<?php

namespace Tests\Feature\Api\V1\User;

use App\Domain\User\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;

class CreateWithClientRoleTest extends ClientUserTestCase
{
    private const array REGISTRATION = [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password123!',
        'password_confirmation' => 'password123!',
    ];

    #[DataProvider('validPasswords')]
    public function test_registration_stores_a_client_and_returns_only_public_fields(string $password): void
    {
        $this->expectOutputString('');
        $data = [
            ...self::REGISTRATION,
            'password' => $password,
            'password_confirmation' => $password,
        ];

        $response = $this->postJson(self::USER_URI, $data, ['Origin' => $this->appUrl])
            ->assertCreated();

        $user = User::sole();
        $response->assertExactJson([
            'data' => [
                'id' => $user->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => 'client',
            ],
        ]);
        $this->assertSame($data['name'], $user->name);
        $this->assertSame($data['email'], $user->email);
        $this->assertSame('client', $user->role->value);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public static function validPasswords(): array
    {
        return [
            'six characters' => ['abcd1!'],
            '72 bytes ASCII' => [str_repeat('a', 70).'1!'],
            '72 bytes Cyrillic' => [str_repeat('ш', 35).'1!'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_registration_returns_422(array $changes, string $field): void
    {
        $this->postJson(self::USER_URI, [...self::REGISTRATION, ...$changes], ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors([$field]);

        $this->assertDatabaseEmpty('users');
    }

    public static function invalidFields(): array
    {
        return [
            'admin role' => [['role' => 'admin'], 'role'],
            'client role' => [['role' => 'client'], 'role'],
            'null role' => [['role' => null], 'role'],
            'empty name' => [['name' => ''], 'name'],
            'null name' => [['name' => null], 'name'],
            'array name' => [['name' => ['test']], 'name'],
            'long name' => [['name' => str_repeat('a', 256)], 'name'],
            'empty email' => [['email' => ''], 'email'],
            'null email' => [['email' => null], 'email'],
            'array email' => [['email' => ['test@example.com']], 'email'],
            'invalid email' => [['email' => 'invalid-email'], 'email'],
            'long email' => [['email' => str_repeat('a', 244).'@example.com'], 'email'],
            'empty confirmation' => [['password_confirmation' => ''], 'password'],
            'mismatched confirmation' => [['password_confirmation' => 'different1!'], 'password'],
        ];
    }

    public function test_empty_request_returns_422_for_all_required_fields(): void
    {
        $this->postJson(self::USER_URI, [], ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['name', 'email', 'password']);

        $this->assertDatabaseEmpty('users');
    }

    public function test_missing_password_confirmation_returns_422(): void
    {
        $data = self::REGISTRATION;
        unset($data['password_confirmation']);

        $this->postJson(self::USER_URI, $data, ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['password']);

        $this->assertDatabaseEmpty('users');
    }

    #[DataProvider('invalidPasswords')]
    public function test_invalid_password_returns_422_even_when_confirmed(mixed $password): void
    {
        $data = [
            ...self::REGISTRATION,
            'password' => $password,
            'password_confirmation' => $password,
        ];

        $this->postJson(self::USER_URI, $data, ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['password']);

        $this->assertDatabaseEmpty('users');
    }

    public static function invalidPasswords(): array
    {
        return [
            'empty' => [''],
            'null' => [null],
            'array' => [['password123!']],
            'no letter' => ['12345!'],
            'no number' => ['abcde!'],
            'no symbol' => ['abcde1'],
            'five characters ASCII' => ['abc1!'],
            'five characters Cyrillic' => ['абв1!'],
            '73 bytes ASCII' => [str_repeat('a', 71).'1!'],
            '73 bytes Cyrillic' => [str_repeat('ш', 35).'a1!'],
            'null byte' => ["abc\0d1!"],
        ];
    }

    public function test_existing_email_returns_422(): void
    {
        $existing = $this->createClient(['email' => self::REGISTRATION['email']]);

        $this->postJson(self::USER_URI, self::REGISTRATION, ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
        $this->assertModelExists($existing);
    }

    public function test_email_taken_after_validation_returns_422_for_email(): void
    {
        // имитируем конкурирующую вставку после валидации, до сохранения модели.
        User::creating(static function (User $user): void {
            DB::table('users')->insert([
                'name' => 'First registrant',
                'email' => $user->email,
                'password' => Hash::make('first123!'),
            ]);
        });

        $this->postJson(self::USER_URI, self::REGISTRATION, ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['email']);

        $this->assertSame('First registrant', User::sole()->name);
    }
}
