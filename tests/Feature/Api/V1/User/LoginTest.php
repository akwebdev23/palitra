<?php

namespace Tests\Feature\Api\V1\User;

use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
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
            ->assertCookie(config('session.cookie'))
            ->assertSessionHas(auth('web')->getName(), $user->getAuthIdentifier());

        $this->assertAuthenticatedAs($user, 'web');
    }

    #[TestWith(['email', 'unknown@example.com'])]
    #[TestWith(['password', 'wrong123!'])]
    public function test_invalid_credentials_do_not_authenticate_the_client(string $field, string $value): void
    {
        $this->createClient(self::CREDENTIALS);

        $this->postJson(self::LOGIN, [...self::CREDENTIALS, $field => $value], ['Origin' => $this->appUrl])
            ->assertUnauthorized()
            ->assertCookie(config('session.cookie'))
            ->assertSessionMissing(auth('web')->getName());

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
    public function test_failed_login_consumes_one_attempt_from_the_configured_limit(int $limit): void
    {
        config(['auth.login_rate_limit' => $limit]);
        $this->createClient(self::CREDENTIALS);

        $this->postJson(self::LOGIN, [...self::CREDENTIALS, 'password' => 'wrong123!'], ['Origin' => $this->appUrl])
            ->assertUnauthorized()
            ->assertHeader('X-RateLimit-Limit', $limit)
            ->assertHeader('X-RateLimit-Remaining', $limit - 1);

        $this->assertGuest('web');
    }

    public function test_overfilled_limit_returns_429_even_with_valid_credentials_and_different_email_case(): void
    {
        $this->createClient(self::CREDENTIALS);
        $this->overfillLoginLimit(strtoupper(self::CREDENTIALS['email']), '127.0.0.1');

        $this->postJson(self::LOGIN, self::CREDENTIALS, ['Origin' => $this->appUrl])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->assertGuest('web');
    }

    #[TestWith(['other@example.com', '127.0.0.1'])]
    #[TestWith([self::CREDENTIALS['email'], '192.0.2.1'])]
    public function test_login_uses_a_separate_limit_for_another_email_or_ip(string $email, string $ip): void
    {
        $user = $this->createClient(self::CREDENTIALS);
        $this->overfillLoginLimit($email, $ip);

        $this->postJson(self::LOGIN, self::CREDENTIALS, ['Origin' => $this->appUrl])
            ->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
    }

    private function overfillLoginLimit(string $email, string $ip): void
    {
        config(['auth.login_rate_limit' => 1]);

        // заполняем счётчик через middleware
        $attempt = Request::create(self::LOGIN, 'POST', ['email' => $email], server: ['REMOTE_ADDR' => $ip]);
        $this->app->make(ThrottleRequests::class)->handle($attempt, fn () => response()->json([], 401), 'login');
    }

    public function test_empty_request_requires_both_credentials(): void
    {
        $this->postJson(self::LOGIN, [], ['Origin' => $this->appUrl])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['email', 'password']);

        $this->assertGuest('web');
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
