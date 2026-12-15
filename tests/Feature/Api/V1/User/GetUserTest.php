<?php

namespace Tests\Feature\Api\V1\User;

use PHPUnit\Framework\Attributes\DataProvider;

class GetUserTest extends ClientUserTestCase
{
    public function test_profile_only_contains_public_fields_of_the_authenticated_user(): void
    {
        $user = $this->createClient();

        $this->actingAs($user, 'web')
            ->getJson(self::USER_URI, ['Origin' => $this->appUrl])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => 'client',
                ],
            ]);
    }

    #[DataProvider('guestHeaders')]
    public function test_profile_returns_json_for_guests(array $headers): void
    {
        $this->get(self::USER_URI, $headers)
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }
}
