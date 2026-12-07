<?php

namespace App\Services\Payments;

use RuntimeException;

class PaymentGatewayException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 502,
    ) {
        parent::__construct($message);
    }
}
