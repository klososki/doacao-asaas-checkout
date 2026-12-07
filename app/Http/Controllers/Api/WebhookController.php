<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentGateway $gateway, PaymentService $payments): JsonResponse
    {
        if ($provider !== $gateway->name()) {
            Log::warning('Webhook para provedor inativo', ['provider' => $provider, 'ativo' => $gateway->name()]);

            return response()->json(['erro' => ['codigo' => 'PROVEDOR_INATIVO']], 404);
        }
        if (! $gateway->validateWebhook($request)) {
            Log::warning('Webhook não autenticado', ['provider' => $provider, 'ip' => $request->ip()]);

            return response()->json(['erro' => ['codigo' => 'NAO_AUTORIZADO']], 401);
        }

        $body = json_decode($request->getContent(), true);
        $event = is_array($body) ? $gateway->parseWebhook($body) : null;
        if (! $event) {
            Log::warning('Webhook com formato inválido', ['provider' => $provider]);

            return response()->json(['erro' => ['codigo' => 'EVENTO_INVALIDO']], 400);
        }

        return response()->json(['recebido' => true] + $payments->handleWebhook($event));
    }
}
