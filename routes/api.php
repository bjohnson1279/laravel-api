<?php

use Illuminate\Support\Facades\Route;

// Dispatch Domain
use App\Domains\Dispatch\Controllers\JobController;
use App\Domains\Dispatch\Controllers\TechnicianController;
use App\Domains\Dispatch\Controllers\DispatchController;
use App\Domains\Dispatch\Controllers\InventoryController;
use App\Domains\Dispatch\Controllers\RoutingController;

// CRM Domain
use App\Domains\CRM\Controllers\CustomerController;
use App\Domains\CRM\Controllers\ContractController;
use App\Domains\CRM\Controllers\PropertyController;

// Billing Domain
use App\Domains\Billing\Controllers\FinanceController;
use App\Domains\Billing\Controllers\StripeWebhookController;

// Comms Domain
use App\Domains\Comms\Controllers\EventController;
use App\Domains\Comms\Controllers\TwilioWebhookController;
use App\Domains\Comms\Controllers\UnsubscribeController;
use App\Domains\Comms\Controllers\ChatController;

// Sales Domain
use App\Domains\Sales\Controllers\CanvassController;
use App\Domains\Sales\Controllers\AgreementController;
use App\Domains\Sales\Controllers\MarketingController;
use App\Domains\Sales\Controllers\TerritoryController;

// HR Domain
use App\Domains\HR\Controllers\HrController;

// Analytics Domain
use App\Domains\Analytics\Controllers\AnalyticsController;
use App\Domains\Analytics\Controllers\PestRiskController;

Route::get('/events', [EventController::class, 'stream']);

Route::prefix('v1')->middleware(['throttle:100,15', \App\Http\Middleware\UsageMetering::class, \App\Http\Middleware\AuditMiddleware::class])->group(function () {
    Route::match(['get', 'post'], '/callbacks/{path?}', [\App\Domains\CRM\Controllers\CallbackController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/inspections/{path?}', [\App\Domains\CRM\Controllers\InspectionController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/commercial/{path?}', [\App\Domains\CRM\Controllers\CommercialController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/profitability/{path?}', [\App\Domains\CRM\Controllers\ProfitabilityController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/recurring/{path?}', [\App\Domains\CRM\Controllers\RecurringController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/devices/{path?}', [\App\Domains\CRM\Controllers\DeviceController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/catalog/{path?}', [\App\Domains\CRM\Controllers\CatalogController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/playbooks/{path?}', [\App\Domains\CRM\Controllers\PlaybookController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/safety/{path?}', [\App\Domains\CRM\Controllers\SafetyController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/inventory-scan/{path?}', [\App\Domains\CRM\Controllers\InventoryScanController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/pricing/{path?}', [\App\Domains\CRM\Controllers\PricingController::class, 'handle'])->where('path', '.*');
    Route::match(['get', 'post'], '/fleet/{path?}', [\App\Domains\CRM\Controllers\Phase9Controller::class, 'handleFleet'])->where('path', '.*');
    Route::match(['get', 'post'], '/triage/{path?}', [\App\Domains\CRM\Controllers\Phase9Controller::class, 'handleTriage'])->where('path', '.*');
    Route::match(['get', 'post'], '/voip/{path?}', [\App\Domains\CRM\Controllers\Phase9Controller::class, 'handleVoip'])->where('path', '.*');
    Route::match(['get', 'post'], '/offline-sync/{path?}', [\App\Domains\CRM\Controllers\Phase9Controller::class, 'handleOfflineSync'])->where('path', '.*');
    Route::match(['get', 'put'], '/visit-calendar/{path?}', [\App\Domains\CRM\Controllers\VisitCalendarController::class, 'handle'])->where('path', '.*');
    Route::get('/health', function () {
        return response()->json(['status' => 'ok', 'service' => 'laravel-api']);
    });
});

// Feature #23: OpenAPI 3.1 Auto-Generation & Interactive Docs
Route::get('/docs/json', function () {
    $paths = [];
    foreach (Route::getRoutes() as $route) {
        $uri = '/' . ltrim($route->uri(), '/');
        if (!str_starts_with($uri, '/api/')) {
            continue;
        }
        foreach ($route->methods() as $method) {
            $m = strtolower($method);
            if ($m === 'head' || $m === 'options') {
                continue;
            }
            $paths[$uri][$m] = [
                'summary' => $route->getActionName(),
                'responses' => ['200' => ['description' => 'OK']],
            ];
        }
    }
    return response()->json([
        'openapi' => '3.1.0',
        'info' => [
            'title' => 'Servicing CRM Laravel API',
            'version' => '1.0.0',
        ],
        'paths' => $paths,
    ]);
});

Route::get('/docs', function () {
    $html = '<!DOCTYPE html><html><head><title>Servicing CRM Laravel API Docs</title>'
        . '<link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css" /></head>'
        . '<body><div id="swagger-ui"></div>'
        . '<script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>'
        . '<script>window.onload=()=>SwaggerUIBundle({url:"/api/docs/json",dom_id:"#swagger-ui"});</script>'
        . '</body></html>';
    return response($html, 200)->header('Content-Type', 'text/html');
});

Route::prefix('v1')->group(function () {

    Route::get('/jobs/calendar', [JobController::class, 'calendar']);
    Route::apiResource('jobs', JobController::class)->only(['index', 'store', 'update']);
    Route::post('/jobs/{id}/clock-in', [JobController::class, 'clockIn']);
    Route::post('/jobs/{id}/clock-out', [JobController::class, 'clockOut']);
    Route::post('/jobs/{id}/signature', [JobController::class, 'recordSignature']);
    Route::get('/jobs/{id}/signature', [JobController::class, 'getSignature']);
    Route::apiResource('contracts', ContractController::class)->only(['index', 'store']);

    // Customers
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::get('/customers/{id}', [CustomerController::class, 'show']);
    Route::get('/customers/{id}/preferences', [CustomerController::class, 'getPreferences']);
    Route::put('/customers/{id}/preferences', [CustomerController::class, 'updatePreferences']);

    // Surveys
    Route::get('/surveys/nps-dashboard', [\App\Http\Controllers\Api\SurveyController::class, 'npsDashboard']);
    Route::get('/surveys', [\App\Http\Controllers\Api\SurveyController::class, 'index']);
    Route::get('/surveys/{id}', [\App\Http\Controllers\Api\SurveyController::class, 'show']);
    Route::post('/surveys', [\App\Http\Controllers\Api\SurveyController::class, 'store']);
    Route::post('/surveys/{id}/respond', [\App\Http\Controllers\Api\SurveyController::class, 'respond']);

    // Booking
    Route::get('/booking/slots', [\App\Http\Controllers\Api\BookingController::class, 'slots']);
    Route::post('/booking', [\App\Http\Controllers\Api\BookingController::class, 'store']);
    Route::post('/booking/{jobId}/reschedule', [\App\Http\Controllers\Api\BookingController::class, 'reschedule']);
    Route::post('/booking/{jobId}/cancel', [\App\Http\Controllers\Api\BookingController::class, 'cancel']);

    // Technicians
    Route::get('/technicians', [TechnicianController::class, 'index']);
    Route::get('/technicians/{id}/schedule', [TechnicianController::class, 'schedule']);
    Route::patch('/technicians/{id}/location', [TechnicianController::class, 'updateLocation']);

    // HR
    Route::get('/hr/documents/{id}/download', [HrController::class, 'downloadDocument']);
    Route::get('/hr/staff', [HrController::class, 'staff']);
    Route::get('/hr/courses', [HrController::class, 'courses']);
    Route::post('/hr/certifications', [HrController::class, 'certifications']);
    Route::get('/hr/onboarding/{userId}/tasks', [HrController::class, 'onboardingTasks']);
    Route::post('/hr/onboarding/upload', [HrController::class, 'uploadDocument']);

    // Sales (Canvass & Territories)
    Route::get('/sales/pins', [CanvassController::class, 'pins']);
    Route::get('/sales/territories', [TerritoryController::class, 'index']);
    Route::get('/sales/territories/{id}', [TerritoryController::class, 'show']);
    Route::post('/sales/territories', [TerritoryController::class, 'store']);
    Route::put('/sales/territories/{id}', [TerritoryController::class, 'update']);
    Route::delete('/sales/territories/{id}', [TerritoryController::class, 'destroy']);
    Route::get('/sales/territories/{id}/analytics', [TerritoryController::class, 'getAnalytics']);
    Route::get('/sales/territories/compliance/do-not-knock', [TerritoryController::class, 'getDoNotKnock']);
    Route::post('/sales/territories/compliance/do-not-knock', [TerritoryController::class, 'storeDoNotKnock']);
    Route::delete('/sales/territories/compliance/do-not-knock/{id}', [TerritoryController::class, 'destroyDoNotKnock']);

    // Analytics
    Route::get('/analytics/dashboard', [AnalyticsController::class, 'dashboard']);
    Route::get('/analytics/labor-costs', [AnalyticsController::class, 'laborCosts']);
    Route::get('/analytics/reports/export', [AnalyticsController::class, 'exportReport']);
    Route::get('/audit-logs', [AnalyticsController::class, 'auditLogs']);
    Route::get('/analytics/pest-risk/climate', [PestRiskController::class, 'getClimate']);
    Route::get('/analytics/pest-risk/heatmap', [PestRiskController::class, 'getHeatmap']);
    Route::get('/analytics/pest-risk/{propertyId}', [PestRiskController::class, 'getPropertyRisk']);
    Route::post('/analytics/pest-risk/recalculate', [PestRiskController::class, 'recalculate']);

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
    Route::get('/public/unsubscribe', [UnsubscribeController::class, 'show']);
    Route::post('/public/unsubscribe', [UnsubscribeController::class, 'unsubscribe']);
    Route::post('/webhooks/stripe', [StripeWebhookController::class, 'handleWebhook']);

    // Agreements
    Route::post('/agreements', [AgreementController::class, 'generate']);
    Route::post('/agreements/{id}/sign', [AgreementController::class, 'sign']);
    Route::get('/agreements/{id}/download', [AgreementController::class, 'download']);

    // Properties
    Route::get('/properties/{id}/photos', [PropertyController::class, 'getPhotos']);
    Route::post('/properties/{id}/photos', [PropertyController::class, 'uploadPhoto']);

    // Marketing Routes
    Route::get('/marketing/campaigns', [MarketingController::class, 'getCampaigns']);
    Route::post('/marketing/campaigns', [MarketingController::class, 'createCampaign']);
    Route::get('/marketing/campaigns/{id}', [MarketingController::class, 'getCampaign']);
    Route::post('/marketing/followups', [MarketingController::class, 'scheduleFollowup']);

    // Route optimization (OSRM trip service)
    Route::post('/routing/optimize', [RoutingController::class, 'optimize']);

    // Inventory & Chemical Routes
    Route::get('/inventory/items', [InventoryController::class, 'getItems']);
    Route::post('/inventory/items', [InventoryController::class, 'createItem']);
    Route::patch('/inventory/items/{id}/quantity', [InventoryController::class, 'updateItemQuantity']);
    Route::get('/inventory/purchase-orders', [InventoryController::class, 'getPurchaseOrders']);
    Route::post('/inventory/purchase-orders', [InventoryController::class, 'createPurchaseOrder']);
    Route::get('/inventory/orders', [InventoryController::class, 'getPurchaseOrders']);
    Route::post('/inventory/orders', [InventoryController::class, 'createPurchaseOrder']);
    Route::get('/inventory/chemical-logs', [InventoryController::class, 'getChemicalLogs']);
    Route::post('/inventory/chemical-logs', [InventoryController::class, 'recordChemicalApplication']);
    Route::get('/inventory/epa-report', [InventoryController::class, 'getEpaComplianceReport']);

    // Live Chat & Comms Routes
    Route::get('/comms/chat/conversations', [ChatController::class, 'getConversations']);
    Route::post('/comms/chat/conversations', [ChatController::class, 'createConversation']);
    Route::get('/comms/chat/conversations/{id}', [ChatController::class, 'getConversation']);
    Route::patch('/comms/chat/conversations/{id}', [ChatController::class, 'updateConversation']);
    Route::put('/comms/chat/conversations/{id}', [ChatController::class, 'updateConversation']);
    Route::post('/comms/chat/conversations/{id}/messages', [ChatController::class, 'sendMessage']);
    Route::get('/comms/chat/canned-responses', [ChatController::class, 'getCannedResponses']);
    Route::post('/comms/chat/canned-responses', [ChatController::class, 'createCannedResponse']);
});

Route::post('/v1/auth/login', [\App\Http\Controllers\Api\AuthController::class, 'login'])->middleware('throttle:10,15');
Route::get('/v1/auth/me', [\App\Http\Controllers\Api\AuthController::class, 'me']);
