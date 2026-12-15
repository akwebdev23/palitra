<?php

namespace App\Domain\User\DTO;

final readonly class CreateClientUserData
{
    public function __construct(
        public string $name,
        public string $email,
        #[\SensitiveParameter] public string $password,
    ) {}
}
