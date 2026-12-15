<?php

namespace Tests\Feature\Api\V1\User;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

class LoginTest extends ClientUserTestCase
{
    private const string LOGIN = '/api/v1/login';

    private const array CREDENTIALS = [
        'email' => 'client@example.com',
        'password' => 'password123!',
    ];

    public function test_login_authenticates_the_client(): void
    {
        $user = $this->createClient(self::CREDENTIALS);

        $this->postJson(self::LOGIN, self::CREDENTIALS, ['Origin' => $this->appUrl])
            ->assertOk()
            ->assertCookie(config('session.cookie'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    #[TestWith(['email', 'unknown@example.com'])]
    #[TestWith(['password', 'wrong123!'])]
    public function test_invalid_credentials_do_not_authenticate_the_client(string $field, string $value): void
    {
        $this->createClient(self::CREDENTIALS);

        $this->postJson(self::LOGIN, [...self::CREDENTIALS, $field => $value], ['Origin' => $this->appUrl])
            ->assertUnauthorized()
            ->assertCookie(config('session.cookie'));

        $this->assertGuest('web');
    }

    public function test_untrusted_origin_cannot_start_a_session_with_valid_credentials(): void
    {
        $this->createClient(self::CREDENTIALS);

        $this->postJson(self::LOGIN, self::CREDENTIALS, ['Origin' => 'https://other.test'])
            ->assertUnauthorized()
            ->assertCookieMissing(config('session.cookie'));

        $this->assertGuest('web');
    }

    #[TestWith([5])]
    #[TestWith([2])]
    public function test_login_throttles_after_the_configured_number_of_attempts(int $limit): void
    {
        config(['auth.login_rate_limit' => $limit]);
        $this->createClient(self::CREDENTIALS);
        $this->withHeader('Origin', $this->appUrl);

        for ($attempt = 1; $attempt <= $limit; $attempt++) {
            $this->postJson(self::LOGIN, ['password' => 'wrong123!'] + self::CREDENTIALS)
                ->assertUnauthorized()
                ->assertHeader('X-RateLimit-Limit', $limit)
                ->assertHeader('X-RateLimit-Remaining', $limit - $attempt);
        }

        $this->postJson(self::LOGIN, self::CREDENTIALS)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $this->assertGuest('web');

        $this->travel(61)->seconds();
        $this->postJson(self::LOGIN, self::CREDENTIALS)->assertOk();
    }

    public function test_login_limit_is_scoped_to_normalized_email_and_client_ip(): void
    {
        config(['auth.login_rate_limit' => 1]);
        $this->withHeader('Origin', $this->appUrl);

        $this->postJson(self::LOGIN, self::CREDENTIALS)->assertUnauthorized();
        $this->postJson(self::LOGIN, ['email' => 'CLIENT@example.com'] + self::CREDENTIALS)
            ->assertTooManyRequests();

        $this->postJson(self::LOGIN, ['email' => 'other@example.com'] + self::CREDENTIALS)
            ->assertUnauthorized();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])
            ->postJson(self::LOGIN, self::CREDENTIALS)
            ->assertUnauthorized();
    }

    public function test_empty_request_requires_both_credentials(): void
    {
        $this->postJson(self::LOGIN, [], ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public static function invalidCredentials(): iterable
    {
        yield 'empty email' => ['email', ''];
        yield 'malformed email' => ['email', 'invalid-email'];
        yield 'long email' => ['email', str_repeat('a', 256).'@example.com'];
        yield 'array email' => ['email', ['client@example.com']];
        yield 'short password' => ['password', 'abc1!'];
        yield 'short Cyrillic password' => ['password', 'шшш1!'];
        yield '73-byte password' => ['password', str_repeat('a', 71).'1!'];
        yield '73-byte Cyrillic password' => ['password', str_repeat('щ', 35).'a1!'];
        yield 'NUL in password' => ['password', "abc\0def1!"];
        yield 'unexpected role' => ['role', 'admin'];
    }

    #[DataProvider('invalidCredentials')]
    public function test_invalid_input_returns_validation_errors(string $field, mixed $value): void
    {
        $this->postJson(self::LOGIN, [...self::CREDENTIALS, $field => $value], ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors([$field]);

        $this->assertGuest('web');
    }
}
