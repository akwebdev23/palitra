<?php

namespace Tests\Feature\Api\V1\User;

use App\Domain\User\Enums\UserRole;
use App\Domain\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class ClientUserTestCase extends TestCase
{
    use RefreshDatabase;

    protected const string USER_URI = '/api/v1/user';

    protected string $appUrl = 'http://palitra.test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => $this->appUrl,
            'sanctum.stateful' => [parse_url($this->appUrl, PHP_URL_HOST)],
        ]);
    }

    protected function createClient(array $attributes = []): User
    {
        return User::factory()->create([...$attributes, 'role' => UserRole::Client]);
    }

    public static function guestHeaders(): iterable
    {
        yield 'no Accept header' => [[]];
        yield 'any content type' => [['Accept' => '*/*']];
        yield 'JSON' => [['Accept' => 'application/json']];
    }
}
