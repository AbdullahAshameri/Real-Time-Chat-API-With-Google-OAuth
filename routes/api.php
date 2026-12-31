<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\MessageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('oauth/google', [GoogleController::class, 'token'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('user', fn (Request $request) => $request->user());
    Route::delete('token', [GoogleController::class, 'revoke']);
    Route::apiResource('messages', MessageController::class)->except('show');
});
