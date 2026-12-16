<?php

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$database = tempnam(sys_get_temp_dir(), 'palitra-http-');
if ($database === false) {
    throw new RuntimeException('Не удалось создать временную базу SQLite.');
}

// отдельный процесс включает CSRF. У каждого запуска свои БД, сессии и ключи Redis.
$env = [
    'APP_ENV' => 'local',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_CONFIG_CACHE' => $database.'.config.php',
    'APP_LOGIN_RATE_LIMIT' => '5',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $database,
    'DB_URL' => '',
    'SESSION_DRIVER' => 'database',
    'SESSION_DOMAIN' => 'null',
    'SESSION_SECURE_COOKIE' => 'false',
    'SANCTUM_STATEFUL_DOMAINS' => '127.0.0.1:*',
    'CACHE_STORE' => 'redis',
    'CACHE_PREFIX' => basename($database).':',
];
$server = new Process([PHP_BINARY, '-S', '127.0.0.1:0', '-t', 'public', 'public/index.php'], $root, $env);

try {
    (new Process([PHP_BINARY, 'artisan', 'migrate', '--no-interaction'], $root, $env))->mustRun();
    $server->setTimeout(90)->start();
    $server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'started'));
    if (! preg_match('~http://127\.0\.0\.1:\d+~', $server->getErrorOutput(), $matches)) {
        throw new RuntimeException('Не удалось запустить HTTP-сервер. '.$server->getErrorOutput());
    }

    $cookies = new CookieJar;
    $http = new Client([
        'base_uri' => $matches[0],
        'headers' => ['Origin' => $matches[0], 'Accept' => 'application/json'],
        'cookies' => $cookies,
        'http_errors' => false,
        'allow_redirects' => false,
        'timeout' => 5,
    ]);

    $post = static function (string $path, array $data, int $status) use ($http, $cookies): ResponseInterface {
        $token = $cookies->getCookieByName('XSRF-TOKEN');
        Assert::assertNotNull($token, 'Отсутствует cookie XSRF-TOKEN.');
        $response = $http->post($path, [
            'headers' => ['X-XSRF-TOKEN' => rawurldecode($token->getValue())],
            'json' => $data,
        ]);
        Assert::assertSame($status, $response->getStatusCode(), "POST $path");

        return $response;
    };

    $credentials = ['email' => 'client@example.com', 'password' => 'password123!'];
    Assert::assertSame(419, $http->post('/api/v1/login', ['json' => $credentials])->getStatusCode());
    Assert::assertSame(204, $http->get('/sanctum/csrf-cookie')->getStatusCode());
    $post('/api/v1/user', [...$credentials, 'name' => 'Test', 'password_confirmation' => $credentials['password']], 201);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $response = $post('/api/v1/login', [...$credentials, 'password' => 'wrong123!'], 401);
        Assert::assertSame((string) (5 - $attempt), $response->getHeaderLine('X-RateLimit-Remaining'));
    }

    $blocked = $post('/api/v1/login', $credentials, 429);
    $retryAfter = (int) $blocked->getHeaderLine('Retry-After');
    Assert::assertGreaterThan(0, $retryAfter);
    Assert::assertLessThanOrEqual(60, $retryAfter);
    echo "Лимит исчерпан. Повторный вход через $retryAfter с.".PHP_EOL;
    sleep($retryAfter + 1);

    $post('/api/v1/login', $credentials, 200);
    $profile = $http->get('/api/v1/user');
    Assert::assertSame(200, $profile->getStatusCode());
    Assert::assertSame($credentials['email'], json_decode($profile->getBody(), true, flags: JSON_THROW_ON_ERROR)['data']['email']);

    // сохраняем cookie до выхода, чтобы проверить именно прежнюю сессию.
    $oldCookies = clone $cookies;
    $post('/api/v1/logout', [], 204);
    Assert::assertSame(401, $http->get('/api/v1/user', ['cookies' => $oldCookies])->getStatusCode());
    Assert::assertSame(401, $http->get('/api/v1/user')->getStatusCode());
    echo 'Проверены CSRF, лимит входа, профиль и завершение сессии.'.PHP_EOL;
} finally {
    $server->stop();
    unlink($database);
}
