<?php

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Dev\LogController;
use App\Http\Controllers\Dev\TestLabController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\PaymentSimulationController;
use App\Http\Controllers\StoreController;
use App\Http\Middleware\DevOnly;
use Illuminate\Support\Facades\Route;

Route::get('/', [StoreController::class, 'index'])->name('store.index');
Route::post('/carrinho', [StoreController::class, 'add'])->name('cart.add');
Route::get('/carrinho', [StoreController::class, 'cart'])->name('cart.show');
Route::patch('/carrinho/{product}', [StoreController::class, 'update'])->whereNumber('product')->name('cart.update');
Route::post('/comprar-agora', [StoreController::class, 'buyNow'])->name('cart.buy-now');

Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:20,1')->name('checkout.store');
Route::get('/pedido/{order:public_id}', [CheckoutController::class, 'show'])->name('orders.show');
Route::get('/pedido/{order:public_id}/status', [CheckoutController::class, 'status'])->middleware('throttle:60,1')->name('orders.status');

Route::get('/doar/{organization}', [DonationController::class, 'show'])->whereNumber('organization')->name('donations.show');
Route::post('/doar/{organization}', [DonationController::class, 'store'])->whereNumber('organization')->middleware('throttle:20,1')->name('donations.store');

Route::get('/pagamento/{payment:external_id}', [PaymentSimulationController::class, 'show'])->name('payments.show');
Route::post('/pagamento/{payment:external_id}/simular', [PaymentSimulationController::class, 'finish'])->name('payments.simulate');
Route::redirect('/pagamento/simulado/{id}', '/pagamento/{id}');

// apenas para a área de testes (não existe em produção)
Route::middleware(DevOnly::class)->prefix('dev')->name('dev.')->group(function () {
    Route::get('/modo/{mode}', [StoreController::class, 'switchMode'])->name('mode');
    Route::get('/testes', [TestLabController::class, 'index'])->name('tests');
    Route::post('/testes/{scenario}', [TestLabController::class, 'run'])->middleware('throttle:120,1')->name('tests.run');
    Route::get('/logs', [LogController::class, 'index'])->name('logs');
    Route::get('/logs/dados', [LogController::class, 'data'])->name('logs.data');
});
