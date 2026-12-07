<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\WebhookController;
use App\Models\Payment;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedPaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentSimulationController extends Controller
{
    public function show(Payment $payment, PaymentGateway $gateway)
    {
        $payment->load('order');
        $simulated = $this->isSimulated($payment, $gateway);
        $pix = $payment->pixInspection();
        $providerStatus = null;
        $providerError = null;

        if ($simulated || $payment->provider === $gateway->name()) {
            try {
                $providerStatus = $gateway->fetchCharge($payment)['status'];
            } catch (PaymentGatewayException $e) {
                $providerError = $e->getMessage();
            }
        } else {
            $providerError = "Este pagamento é do provedor \"{$payment->provider}\", mas o ativo agora é \"{$gateway->name()}\".";
        }

        return view('payments.show', compact('payment', 'providerStatus', 'providerError', 'simulated', 'pix'));
    }

    public function finish(Request $request, Payment $payment, PaymentGateway $gateway, PaymentService $payments)
    {
        $data = $request->validate([
            'result' => ['required', 'in:'.implode(',', SimulatedPaymentGateway::RESULTS)],
            'delivery' => ['nullable', 'in:normal,duplicated,lost'],
        ]);
        abort_if(app()->isProduction(), 404);
        if (! $this->isSimulated($payment, $gateway)) {
            return redirect()->route('payments.show', $payment)
                ->withErrors(['pagamento' => 'Pix da API não pode ser aprovado por aqui: pague no app do banco ou no sandbox do provedor.']);
        }

        $body = $gateway->simulate($payment->external_id, $data['result']);
        abort_unless($body, 404);

        $deliveries = ['normal' => 1, 'duplicated' => 2, 'lost' => 0][$data['delivery'] ?? 'normal'];
        $log = [];
        for ($i = 1; $i <= $deliveries; $i++) {
            $response = $this->deliver($body, $gateway, $payments);
            $log[] = "Entrega {$i}: HTTP {$response['http']}, ".match (true) {
                $response['http'] !== 200 => 'recusada',
                $response['duplicado'] ?? false => 'duplicada, ignorada',
                default => 'processada ('.($response['resultado'] ?? '?').')',
            };
        }

        $message = $deliveries === 0
            ? 'Webhook perdido: o pedido será atualizado pela consulta ao provedor.'
            : implode(' | ', $log);

        return redirect()->route('orders.show', $payment->order->public_id)->with('success', $message);
    }

    private function deliver(array $body, PaymentGateway $gateway, PaymentService $payments): array
    {
        $token = (string) config('payments.webhook_token');
        if ($token === '') {
            Log::notice('PAYMENT_WEBHOOK_TOKEN vazio: simulador entregou o evento sem autenticação');

            return ['http' => 200] + $payments->handleWebhook($gateway->parseWebhook($body));
        }

        $request = Request::create('/api/webhooks/simulated', 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIMULATOR_TOKEN' => $token,
        ], content: json_encode($body));

        $response = app(WebhookController::class)($request, 'simulated', $gateway, $payments);

        return ['http' => $response->getStatusCode()] + (array) $response->getData(true);
    }

    private function isSimulated(Payment $payment, PaymentGateway $gateway): bool
    {
        return ! app()->isProduction() && $gateway instanceof SimulatedPaymentGateway && $payment->isSimulated();
    }
}
