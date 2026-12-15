<?php

namespace App\Helpers;

use Illuminate\Support\Str;

final class LoginRateLimitKey
{
    public static function from(string $email, string $ip): string
    {
        return Str::transliterate(Str::lower($email)).'|'.$ip;
    }
}
