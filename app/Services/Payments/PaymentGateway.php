<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function name(): string;

    public function createCheckout(Order $order, array $context): array;

    public function fetchCharge(Payment $payment): array;

    public function validateWebhook(Request $request): bool;

    public function parseWebhook(array $body): ?array;
}
