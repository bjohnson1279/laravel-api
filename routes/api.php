<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\ContractController;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json(['status' => 'ok', 'service' => 'laravel-api']);
    });

    Route::apiResource('jobs', JobController::class)->only(['index', 'store']);
    Route::apiResource('contracts', ContractController::class)->only(['index', 'store']);

    // Finance Routes
    Route::prefix('finance')->group(function () {
        Route::get('/quotes', [\App\Http\Controllers\FinanceController::class, 'getQuotes']);
        Route::post('/quotes', [\App\Http\Controllers\FinanceController::class, 'createQuote']);
        Route::patch('/quotes/{quote}/accept', [\App\Http\Controllers\FinanceController::class, 'acceptQuote']);
        
        Route::post('/payments', [\App\Http\Controllers\FinanceController::class, 'recordPayment']);
        Route::post('/integrations/erp/sync', [\App\Http\Controllers\FinanceController::class, 'triggerErpSync']);
    });

    // Dispatch Routes
    Route::prefix('dispatch')->group(function () {
        Route::post('/optimize', [\App\Http\Controllers\DispatchController::class, 'optimizeRoute']);
        Route::post('/emergency', [\App\Http\Controllers\DispatchController::class, 'emergencyDispatch']);
    });
});
