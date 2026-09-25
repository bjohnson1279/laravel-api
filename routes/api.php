<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\TechnicianController;
use App\Http\Controllers\Api\HrController;
use App\Http\Controllers\Api\CanvassController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\TwilioWebhookController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\DispatchController;
Route::get('/events', [EventController::class, 'stream']);

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json(['status' => 'ok', 'service' => 'laravel-api']);
    });

    Route::apiResource('jobs', JobController::class)->only(['index', 'store', 'update']);
    Route::apiResource('contracts', ContractController::class)->only(['index', 'store']);

    // Customers
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::get('/customers/{id}', [CustomerController::class, 'show']);

    // Technicians
    Route::get('/technicians', [TechnicianController::class, 'index']);
    Route::get('/technicians/{id}/schedule', [TechnicianController::class, 'schedule']);
    Route::patch('/technicians/{id}/location', [TechnicianController::class, 'updateLocation']);

    // HR
    Route::get('/hr/staff', [HrController::class, 'staff']);
    Route::get('/hr/courses', [HrController::class, 'courses']);
    Route::post('/hr/certifications', [HrController::class, 'certifications']);
    Route::get('/hr/onboarding/{userId}/tasks', [HrController::class, 'onboardingTasks']);
    Route::post('/hr/onboarding/upload', [HrController::class, 'uploadDocument']);

    // Sales (Canvass)
    Route::get('/sales/pins', [CanvassController::class, 'pins']);

    // Analytics
    Route::get('/analytics/dashboard', [AnalyticsController::class, 'dashboard']);

    // Finance Routes
    Route::prefix('finance')->group(function () {
        Route::get('/quotes', [FinanceController::class, 'getQuotes']);
        Route::post('/quotes', [FinanceController::class, 'createQuote']);
        Route::patch('/quotes/{quote}/accept', [FinanceController::class, 'acceptQuote']);
        
        Route::post('/payments', [FinanceController::class, 'recordPayment']);
        Route::post('/integrations/erp/sync', [FinanceController::class, 'triggerErpSync']);
        
        Route::get('/invoices', [FinanceController::class, 'getInvoices']);
        Route::post('/invoices', [FinanceController::class, 'createInvoice']);
        Route::patch('/invoices/{invoice}/status', [FinanceController::class, 'markInvoicePaid']);
        Route::get('/report', [FinanceController::class, 'getFinancialReport']);
    });

    // Dispatch Routes
    Route::prefix('dispatch')->group(function () {
        Route::post('/optimize', [DispatchController::class, 'optimizeRoute']);
        Route::post('/emergency', [DispatchController::class, 'emergencyDispatch']);
        Route::post('/auto-schedule', [DispatchController::class, 'autoSchedule']);
        Route::post('/commit-schedule', [DispatchController::class, 'commitSchedule']);
    });

    // Webhooks
    Route::post('/webhooks/twilio/sms', [TwilioWebhookController::class, 'handleInboundSms']);
    Route::post('/webhooks/twilio/voice-gather', [TwilioWebhookController::class, 'handleVoiceGather']);
});

use App\Http\Controllers\AgreementController;
use App\Http\Controllers\Api\PropertyController;

Route::prefix('v1')->group(function () {
    Route::post('/agreements', [AgreementController::class, 'generate']);
    Route::post('/agreements/{id}/sign', [AgreementController::class, 'sign']);
    Route::get('/agreements/{id}/download', [AgreementController::class, 'download']);
    
    Route::get('/properties/{id}/photos', [PropertyController::class, 'getPhotos']);
    Route::post('/properties/{id}/photos', [PropertyController::class, 'uploadPhoto']);

    // Marketing Routes
    Route::get('/marketing/campaigns', [\App\Http\Controllers\MarketingController::class, 'getCampaigns']);
    Route::post('/marketing/campaigns', [\App\Http\Controllers\MarketingController::class, 'createCampaign']);

    // Inventory Routes
    Route::get('/inventory/items', [\App\Http\Controllers\InventoryController::class, 'getItems']);
    Route::post('/inventory/items', [\App\Http\Controllers\InventoryController::class, 'createItem']);
});

