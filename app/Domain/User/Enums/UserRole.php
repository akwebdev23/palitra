<?php

namespace App\Domain\User\Enums;

enum UserRole: string
{
    case Client = 'client';
    case Admin = 'admin';
}
