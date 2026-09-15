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
});
