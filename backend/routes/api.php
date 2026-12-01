<?php

use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\CreditPackageController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

// Public auth & payment webhook endpoints
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/verify-2fa', [AuthController::class, 'verify2fa']);
Route::post('/webhooks/razorpay', [PaymentController::class, 'handleWebhook']);
Route::post('/webhooks/stripe', [PaymentController::class, 'handleWebhook']);

// Protected Super-Admin Panel API
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/toggle-2fa', [AuthController::class, 'toggle2fa']);

    // Dashboard (all authenticated roles; finance metrics filtered inside controller)
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Audit logs (super_admin only)
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware('role:super_admin');

    // Organizations
    Route::get('/organizations', [OrganizationController::class, 'index']);
    Route::get('/organizations/export', [OrganizationController::class, 'export']);
    Route::get('/organizations/{id}', [OrganizationController::class, 'show']);

    Route::middleware('role:super_admin,support')->group(function () {
        Route::post('/organizations', [OrganizationController::class, 'store']);
        Route::put('/organizations/{id}', [OrganizationController::class, 'update']);
        Route::post('/organizations/{id}/toggle-status', [OrganizationController::class, 'toggleStatus']);
        Route::post('/organizations/bulk', [OrganizationController::class, 'bulk']);
    });

    Route::middleware('role:super_admin')->group(function () {
        Route::delete('/organizations/{id}', [OrganizationController::class, 'destroy']);
        Route::post('/organizations/{id}/restore', [OrganizationController::class, 'restore']);
    });

    // Agents (finance can read; super_admin & support can CRUD)
    Route::get('/agents', [AgentController::class, 'index']);
    Route::middleware('role:super_admin,support')->group(function () {
        Route::post('/agents', [AgentController::class, 'store']);
        Route::put('/agents/{id}', [AgentController::class, 'update']);
        Route::delete('/agents/{id}', [AgentController::class, 'destroy']);
    });

    // Credit Packages (all can read; super_admin can CRUD)
    Route::get('/packages', [CreditPackageController::class, 'index']);
    Route::get('/packages/purchases', [CreditPackageController::class, 'purchases'])
        ->middleware('role:super_admin,finance');

    Route::middleware('role:super_admin')->group(function () {
        Route::post('/packages', [CreditPackageController::class, 'store']);
        Route::put('/packages/{id}', [CreditPackageController::class, 'update']);
        Route::delete('/packages/{id}', [CreditPackageController::class, 'destroy']);
    });

    // Payments & Stripe Settings
    Route::get('/payments/settings', [PaymentController::class, 'getSettings'])
        ->middleware('role:super_admin,finance');
    Route::put('/payments/settings', [PaymentController::class, 'updateSettings'])
        ->middleware('role:super_admin');
    Route::post('/payments/checkout', [PaymentController::class, 'createCheckoutSession'])
        ->middleware('role:super_admin');

    // Finance (super_admin & finance only)
    Route::middleware('role:super_admin,finance')->group(function () {
        Route::get('/finance/ledger', [FinanceController::class, 'ledger']);
        Route::get('/finance/ledger/export', [FinanceController::class, 'exportLedger']);
        Route::get('/finance/org-summary', [FinanceController::class, 'orgSummary']);
        Route::post('/finance/send-monthly-report', [FinanceController::class, 'dispatchMonthlyReport']);
    });

    // Campaigns (super_admin & support; finance cannot run/manage campaigns)
    Route::middleware('role:super_admin,support')->group(function () {
        Route::get('/campaigns', [CampaignController::class, 'index']);
        Route::post('/campaigns', [CampaignController::class, 'store']);
        Route::get('/campaigns/{id}', [CampaignController::class, 'show']);
        Route::post('/campaigns/{id}/pause', [CampaignController::class, 'pause']);
        Route::post('/campaigns/{id}/resume', [CampaignController::class, 'resume']);
        Route::post('/campaigns/{id}/stop', [CampaignController::class, 'stop']);
        Route::get('/campaigns/{id}/export', [CampaignController::class, 'export']);
    });
});
