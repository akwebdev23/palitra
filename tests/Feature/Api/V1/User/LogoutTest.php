<?php

namespace Tests\Feature\Api\V1\User;

use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;

class LogoutTest extends ClientUserTestCase
{
    public function test_logout_invalidates_the_saved_session(): void
    {
        $user = $this->createClient();
        $guard = Auth::guard('web');
        $session = session()->driver();
        $this->withSession(['draft' => 'booking']);
        $guard->login($user);
        $session->save();

        $oldId = $session->getId();
        $oldToken = $session->token();
        $this->assertSame($user->getAuthIdentifier(), $session->get($guard->getName()));
        $this->assertSame('booking', $session->get('draft'));

        // запрос должен восстановить сессию из cookie, без данных из памяти.
        $guard->forgetUser();
        $session->flush();

        $this->withCredentials()
            ->withCookie($session->getName(), $oldId)
            ->postJson('/api/v1/logout', headers: ['Origin' => $this->appUrl])
            ->assertNoContent()
            ->assertCookie($session->getName(), $session->getId())
            ->assertSessionMissing($guard->getName())
            ->assertSessionMissing('draft');

        $this->assertGuest('web');
        $this->assertNotSame($oldId, $session->getId());
        $this->assertEmpty($session->getHandler()->read($oldId));
        $this->assertNotEmpty($session->token());
        $this->assertNotSame($oldToken, $session->token());
    }

    #[DataProvider('guestHeaders')]
    public function test_logout_returns_json_for_guests(array $headers): void
    {
        $this->post('/api/v1/logout', headers: $headers)
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }
}
