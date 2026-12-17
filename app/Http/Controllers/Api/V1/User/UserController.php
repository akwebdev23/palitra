<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Domain\User\Actions\CreateClientUserAction;
use App\Domain\User\Exceptions\EmailAlreadyExistsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\CreateClientUserRequest;
use App\Http\Requests\Api\V1\User\LoginRequest;
use App\Http\Resources\Api\V1\User\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Routing\Attributes\Controllers\WithoutMiddleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

#[Middleware('auth:sanctum')]
class UserController extends Controller
{
    #[WithoutMiddleware('auth:sanctum')]
    public function createClientUser(CreateClientUserRequest $request, CreateClientUserAction $createAction): UserResource
    {
        try {
            $user = $createAction->handle($request->toActionData());
        } catch (EmailAlreadyExistsException) {
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }

        return new UserResource($user);
    }

    #[WithoutMiddleware('auth:sanctum')]
    #[Middleware('throttle:login')]
    public function loginClientUser(LoginRequest $request): JsonResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);

        if (! $request->hasSession() || ! Auth::guard('web')->attempt($credentials)) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        return response()->json([], 200);
    }

    public function getClientUser(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logoutClientUser(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
