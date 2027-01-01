<?php

use App\Http\Controllers\Auth\OidcController;
use App\Http\Controllers\Auth\OidcNudgeController;
use App\Http\Controllers\McpAuthorizationController;
use App\Http\Controllers\OrderReceiptController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/app/login');
});

// Receipts live on a private disk, so they are streamed behind the policy.
Route::get('/app/orders/{order}/receipts/{index}', OrderReceiptController::class)
    ->whereNumber('index')
    ->middleware('auth')
    ->name('orders.receipts.show');

// Optional OpenID Connect login (config/login.php), 404 while AUTH_OIDC_ENABLED is off.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/auth/oidc/redirect', [OidcController::class, 'redirect'])->name('oidc.redirect');
    Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
});

// "Later" on the banner offering to link the OIDC sign-in (AUTH_OIDC_NUDGE).
Route::post('/auth/oidc/nudge/dismiss', [OidcNudgeController::class, 'dismiss'])
    ->middleware(['auth', 'throttle:20,1'])
    ->name('oidc.nudge.dismiss');

// Approval of AI clients (MCP) with the permissions the user ticked, then Passport's approval.
Route::post('/oauth/authorize/mcp', [McpAuthorizationController::class, 'approve'])
    ->middleware('auth')
    ->name('mcp.authorize.approve');

// Filament handles user and admin panels and pages. No other application GET routes needed here.
