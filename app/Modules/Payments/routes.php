<?php

use App\Modules\Payments\Http\Controllers\PaymentRetryController;
use App\Modules\Payments\Http\Controllers\PaymentReturnController;
use App\Modules\Payments\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Payments team - Payments

Route::post('/payments/webhook', WebhookController::class)->name('payments.webhook');

// Pages the gateway sends the customer back to.
Route::middleware('auth')->group(function () {
    Route::get('/payments/success', [PaymentReturnController::class, 'success'])->name('payments.success');
    Route::get('/payments/failed', [PaymentReturnController::class, 'failed'])->name('payments.failed');

    // "Pay again" for a pending online payment.
    Route::post('/payments/{payment}/retry', PaymentRetryController::class)->name('payments.retry');
});
