<?php

use App\Http\Controllers\Api\OrderApiController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/produtos', [OrderApiController::class, 'products']);
    Route::post('/pedidos/cotacao', [OrderApiController::class, 'quote']);
    Route::post('/pedidos', [OrderApiController::class, 'store']);
    Route::get('/pedidos/{order:public_id}', [OrderApiController::class, 'show']);
    Route::post('/pedidos/{order:public_id}/checkout', [OrderApiController::class, 'checkout']);
    Route::post('/pedidos/{order:public_id}/sincronizar', [OrderApiController::class, 'sync']);
    Route::get('/ongs', [OrderApiController::class, 'organizations']);
    Route::post('/doacoes', [OrderApiController::class, 'donate']);
});

Route::post('/webhooks/{provider}', WebhookController::class)->middleware('throttle:300,1')->name('webhooks.receive');
