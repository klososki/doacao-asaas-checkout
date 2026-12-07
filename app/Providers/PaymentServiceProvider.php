<?php

namespace App\Providers;

use App\Services\Payments\AsaasPaymentGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SimulatedPaymentGateway;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function ($app) {
            return match (config('payments.driver')) {
                'simulated' => $app->make(SimulatedPaymentGateway::class),
                'asaas' => $app->make(AsaasPaymentGateway::class),
                default => throw new InvalidArgumentException('PAYMENT_DRIVER inválido.'),
            };
        });
    }
}
