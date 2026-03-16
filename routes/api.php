<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\ServiceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// ── Public auth routes ───────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login',    [AuthController::class, 'login']);
});

// ── Protected routes (require Bearer token) ──────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Clients
    Route::apiResource('clients', ClientController::class);

    // Products
    Route::apiResource('products', ProductController::class);

    // Services
    Route::apiResource('services', ServiceController::class);

    // Sales (no update/delete – sales are immutable once recorded)
    Route::get('sales',         [SaleController::class, 'index']);
    Route::post('sales',        [SaleController::class, 'store']);
    Route::get('sales/{sale}',  [SaleController::class, 'show']);
});
