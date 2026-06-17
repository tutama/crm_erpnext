<?php

use App\Http\Controllers\LeadController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;

// Dashboard UI
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// Lead API
Route::post('/leads', [LeadController::class, 'store']);
Route::patch('/leads/{id}/stage', [LeadController::class, 'updateStage']);

// Contract API
Route::post('/contracts', [ContractController::class, 'store']);
Route::get('/contracts/{id}', [ContractController::class, 'show']);
Route::post('/contracts/{id}/sign', [ContractController::class, 'sign']);
Route::post('/contracts/{id}/retry-invoice', [ContractController::class, 'retryInvoice']);

// Webhooks
Route::post('/webhooks/esignature', [WebhookController::class, 'handleEsignature']);
Route::post('/webhooks/payment', [WebhookController::class, 'handlePayment']);
Route::post('/webhooks/xendit', [WebhookController::class, 'handleXenditWebhook']);

// Reconciliation manual trigger
Route::post('/reconcile', function () {
    Artisan::call('crm:reconcile');
    $output = Artisan::output();
    return redirect()->route('dashboard')->with('success', 'Artisan crm:reconcile output: ' . ($output ?: 'Completed successfully.'));
});
