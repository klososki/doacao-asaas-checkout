<?php

namespace App\Services\Payments;

final class WebhookToken
{
    public static function matches(?string $received): bool
    {
        $expected = (string) config('payments.webhook_token');

        return preg_match('/^\S{32,255}$/', $expected) === 1
            && is_string($received)
            && hash_equals($expected, $received);
    }
}
