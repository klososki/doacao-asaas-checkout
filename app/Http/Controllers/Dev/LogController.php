<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\PaymentStatus;
use App\Support\LogReader;
use App\Support\Money;
use App\Support\StoreMode;
use Illuminate\Support\Facades\DB;
use Throwable;

class LogController extends Controller
{
    public function index()
    {
        return view('dev.logs');
    }

    public function data()
    {
        return response()->json([
            'ambiente' => $this->environment(),
            'logs' => LogReader::tail(80),
            'webhooks' => DB::table('payment_events')->orderByDesc('id')->limit(15)
                ->get(['provider', 'event_id', 'type', 'result', 'external_reference', 'received_at']),
            'historico' => DB::table('order_status_histories as h')
                ->join('orders as o', 'o.id', '=', 'h.order_id')
                ->orderByDesc('h.id')->limit(15)
                ->get(['o.public_id', 'h.from_status', 'h.to_status', 'h.source', 'h.created_at'])
                ->map(fn ($h) => [
                    'public_id' => $h->public_id,
                    'from_status' => $h->from_status ? PaymentStatus::label($h->from_status) : null,
                    'to_status' => PaymentStatus::label($h->to_status),
                    'source' => PaymentStatus::source($h->source),
                    'created_at' => $h->created_at,
                ]),
            'pedidos' => Order::with('payments')->latest('id')->limit(10)->get()->map(fn (Order $o) => [
                'id' => $o->public_id,
                'url' => route('orders.show', $o->public_id),
                'tipo' => $o->type,
                'total' => Money::brl($o->total_cents),
                'status' => PaymentStatus::label($o->status),
                'badge' => PaymentStatus::badge($o->status),
                'provedor' => $o->payments->last()?->provider,
                'status_provedor' => $o->payments->last()?->provider_status,
                'criado' => $o->created_at?->timezone('America/Sao_Paulo')->format('d/m H:i:s'),
            ]),
            'contagem' => Order::query()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status')
                ->mapWithKeys(fn ($total, $status) => [PaymentStatus::label($status) => $total]),
        ]);
    }

    private function environment(): array
    {
        try {
            DB::connection()->getPdo();
            $db = DB::connection()->getDriverName().' ('.DB::connection()->getDatabaseName().'): conectado';
        } catch (Throwable $e) {
            $db = 'erro: '.$e->getMessage();
        }

        return [
            'Ambiente' => app()->environment(),
            'Banco de dados' => $db,
            'Provedor de pagamento' => config('payments.driver'),
            'Modo da loja' => StoreMode::current(),
            'Token de webhook' => strlen((string) config('payments.webhook_token')) >= 32 ? 'configurado' : 'NÃO configurado',
            'HTTPS' => request()->isSecure() ? 'sim' : 'não',
        ];
    }
}
