<?php

namespace Tests\Feature\Api;

use App\Domain\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RouteNotFoundTest extends TestCase
{
    use RefreshDatabase;

    public static function methods(): iterable
    {
        yield ['GET'];
        yield ['POST'];
    }

    #[DataProvider('methods')]
    public function test_unknown_api_route_returns_json_for_guests(string $method): void
    {
        $this->call($method, '/api/v1/unknown')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    #[DataProvider('methods')]
    public function test_unknown_api_route_returns_json_for_authenticated_users(string $method): void
    {
        $this->actingAs(User::factory()->create(), 'web')
            ->call($method, '/api/v1/unknown')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }
}
