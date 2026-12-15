<?php

namespace App\Http\Requests\Api\V1\User;

use App\Domain\User\DTO\CreateClientUserData;
use App\Rules\User\PasswordCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class CreateClientUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'max:255', 'email:rfc', 'unique:users,email'],
            'password' => [
                'bail',
                'required',
                'string',
                new PasswordCheck,
                Password::min(6)->letters()->numbers()->symbols(),
                'confirmed',
            ],
            'role' => ['missing'],
        ];
    }

    public function toActionData(): CreateClientUserData
    {
        return new CreateClientUserData(...$this->safe()->only(['name', 'email', 'password']));
    }
}
