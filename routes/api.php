<?php

use App\Http\Controllers\Api\V1\User\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [UserController::class, 'loginClientUser']);
Route::post('/logout', [UserController::class, 'logoutClientUser']);
Route::controller(UserController::class)->prefix('user')->group(function () {
    Route::get('/', 'getClientUser');
    Route::post('/', 'createClientUser');
});
