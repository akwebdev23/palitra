<?php

namespace Tests\Unit;

use App\Helpers\LoginRateLimitKey;
use PHPUnit\Framework\TestCase;

class LoginRateLimitKeyTest extends TestCase
{
    public function test_normalizes_email_and_preserves_the_client_ip(): void
    {
        $this->assertSame('test@test.rf|127.0.0.1', LoginRateLimitKey::from('Тест@тест.рф', '127.0.0.1'));
    }
}
