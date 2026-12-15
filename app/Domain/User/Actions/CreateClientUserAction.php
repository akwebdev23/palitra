<?php

namespace App\Domain\User\Actions;

use App\Domain\User\DTO\CreateClientUserData;
use App\Domain\User\Enums\UserRole;
use App\Domain\User\Exceptions\EmailAlreadyExistsException;
use App\Domain\User\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class CreateClientUserAction
{
    public function handle(CreateClientUserData $data): User
    {
        try {
            return User::create([
                'name' => $data->name,
                'email' => $data->email,
                'password' => $data->password,
                'role' => UserRole::Client,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // MySQL сообщает имя нарушенного индекса, SQLite — список столбцов.
            if ($exception->index !== 'users_email_unique' && $exception->columns !== ['email']) {
                throw $exception;
            }

            throw new EmailAlreadyExistsException('Email already exists.', previous: $exception);
        }
    }
}
