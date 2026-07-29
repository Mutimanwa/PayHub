<?php

use App\Application\Http\Controllers\AuthController;
use App\Application\Http\Controllers\RolePermissionController;
use App\Application\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [SessionController::class, 'login']);
Route::middleware('auth:sanctum')->post('/logout', [SessionController::class, 'logout']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/roles', [RolePermissionController::class, 'createRole']);
    Route::post('/permissions', [RolePermissionController::class, 'createPermission']);
    Route::post('/roles/permissions', [RolePermissionController::class, 'assignPermission']);
});
