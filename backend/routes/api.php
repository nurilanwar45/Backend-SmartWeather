<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Student\LocationController;
use App\Http\Controllers\Student\ProfileController;
use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'SmartWeather Backend',

    ]);
});
Route::get('/weather/current', [WeatherController::class, 'current'])
    ->middleware('throttle:weather');
Route::get('/weather/forecast', [WeatherController::class, 'forecast'])
    ->middleware('throttle:weather');
Route::post('/auth/register', RegisterController::class)
    ->middleware('throttle:register');
Route::post('/auth/login', LoginController::class)
    ->middleware('throttle:login');
Route::get('/auth/me', MeController::class)
    ->middleware('auth:sanctum');
Route::post('/auth/logout', LogoutController::class)
    ->middleware('auth:sanctum');
Route::get('/student/profile', [ProfileController::class, 'show'])
    ->middleware('auth:sanctum');
Route::put('/student/profile', [ProfileController::class, 'update'])
    ->middleware('auth:sanctum');
Route::get('/student/locations', [LocationController::class, 'index'])
    ->middleware('auth:sanctum');
Route::post('/student/locations', [LocationController::class, 'store'])
    ->middleware('auth:sanctum');
Route::put('/student/locations/{location}', [LocationController::class, 'update'])
    ->whereNumber('location')
    ->middleware('auth:sanctum');
