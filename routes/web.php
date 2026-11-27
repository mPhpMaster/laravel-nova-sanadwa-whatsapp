<?php

use Illuminate\Support\Facades\Route;
use MPhpMaster\NovaSanadwaWhatsApp\Http\Controllers\ContactsExportController;
use MPhpMaster\NovaSanadwaWhatsApp\Http\Controllers\DiagnosticsController;
use MPhpMaster\NovaSanadwaWhatsApp\Http\Controllers\SanadwaWebhookController;

// Signed SanadWA webhook (no session / CSRF).
if ($webhook = config('whatsapp.routes.webhook')) {
    Route::post($webhook, SanadwaWebhookController::class)
        ->middleware((array) config('whatsapp.routes.webhook_middleware', []))
        ->name('whatsapp.webhook');
}

// Diagnostics page (shown inside Nova as an iframe) and the contacts CSV download.
if ($prefix = config('whatsapp.routes.admin_prefix')) {
    $middleware = (array) config('whatsapp.routes.admin_middleware', ['web', 'auth']);
    if (class_exists(\Laravel\Nova\Http\Middleware\Authenticate::class)) {
        $middleware = array_values(array_diff($middleware, ['auth']));
        $middleware[] = \Laravel\Nova\Http\Middleware\Authenticate::class;
    }

    Route::middleware($middleware)->prefix($prefix)->name('whatsapp.')->group(function () {
        Route::get('diagnostics', [DiagnosticsController::class, 'show'])->name('diagnostics');
        Route::get('diagnostics/status', [DiagnosticsController::class, 'status'])->name('diagnostics.status');
        Route::get('diagnostics/failures', [DiagnosticsController::class, 'failures'])->name('diagnostics.failures');
        Route::get('diagnostics/deliveries', [DiagnosticsController::class, 'deliveries'])->name('diagnostics.deliveries');
        // Throttled: every test send costs a real message.
        Route::post('diagnostics/send', [DiagnosticsController::class, 'send'])->middleware('throttle:20,1')->name('diagnostics.send');
        Route::post('diagnostics/webhook-test', [DiagnosticsController::class, 'webhookTest'])->middleware('throttle:30,1')->name('diagnostics.webhook-test');
        Route::get('contacts/export/{token}', ContactsExportController::class)->name('contacts.export');
    });
}
