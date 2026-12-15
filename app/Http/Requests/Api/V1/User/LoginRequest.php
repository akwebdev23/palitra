<?php

namespace App\Http\Requests\Api\V1\User;

use App\Rules\User\PasswordCheck;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'max:255', 'email:rfc'],
            'password' => ['bail', 'required', 'string', 'min:6', new PasswordCheck],
            'role' => ['missing'],
        ];
    }
}
