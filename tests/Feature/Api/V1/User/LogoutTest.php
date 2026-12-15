<?php

namespace Tests\Feature\Api\V1\User;

use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;

class LogoutTest extends ClientUserTestCase
{
    public function test_logout_invalidates_the_session_and_rejects_the_previous_cookie(): void
    {
        $user = $this->createClient(['password' => 'password123!']);
        $cookie = config('session.cookie');
        $this->withCredentials()->withHeader('Origin', $this->appUrl);

        $login = $this->withSession(['draft' => 'booking'])
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password123!'])
            ->assertOk()
            ->assertCookie($cookie);
        $sessionCookie = $login->getCookie($cookie, decrypt: false)->getValue();
        $sessionId = $login->getCookie($cookie)->getValue();

        $this->withUnencryptedCookie($cookie, $sessionCookie);
        $this->resetRequestState();
        $this->getJson(self::USER_URI)
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertSessionHas('draft', 'booking');

        $this->resetRequestState();
        $logout = $this->postJson('/api/v1/logout')
            ->assertNoContent()
            ->assertCookie($cookie)
            ->assertSessionMissing('draft');
        $this->assertNotSame($sessionId, $logout->getCookie($cookie)->getValue());
        $this->assertGuest('web');

        $this->resetRequestState();
        $this->getJson(self::USER_URI)->assertUnauthorized()->assertSessionMissing('draft');
    }

    private function resetRequestState(): void
    {
        // запрос должен восстановить сессию из cookie, без данных из памяти.
        Auth::forgetGuards();
        session()->flush();
    }

    #[DataProvider('guestHeaders')]
    public function test_logout_returns_json_for_guests(array $headers): void
    {
        $this->post('/api/v1/logout', headers: $headers)
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }
}
