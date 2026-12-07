<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Organization;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Services\Payments\PaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public const MAX_QUANTITY = 20;

    public function quote(array $cart, bool $lock = false): array
    {
        if ($cart === []) {
            throw ValidationException::withMessages(['itens' => 'O carrinho está vazio.']);
        }

        $query = Product::whereIn('id', array_keys($cart))->where('active', true);
        $products = ($lock ? $query->lockForUpdate() : $query)->get()->keyBy('id');

        $lines = [];
        $total = 0;
        foreach ($cart as $productId => $quantity) {
            $product = $products->get((int) $productId);
            if (! $product) {
                throw ValidationException::withMessages(['itens' => 'Um produto não está mais disponível.']);
            }
            if ((int) $quantity < 1 || (int) $quantity > self::MAX_QUANTITY) {
                throw ValidationException::withMessages(['itens' => 'Quantidade inválida no carrinho.']);
            }
            $subtotal = $product->price_cents * (int) $quantity;
            $total += $subtotal;
            $lines[] = [
                'produto_id' => $product->id,
                'nome' => $product->name,
                'quantidade' => (int) $quantity,
                'preco_unitario_centavos' => $product->price_cents,
                'subtotal_centavos' => $subtotal,
            ];
        }

        return ['itens' => $lines, 'subtotal_centavos' => $total, 'total_centavos' => $total];
    }

    public function create(array $buyer, array $cart): Order
    {
        return DB::transaction(function () use ($buyer, $cart) {
            $quote = $this->quote($cart, lock: true);

            $order = Order::create([
                'public_id' => (string) Str::uuid(),
                'type' => Order::TYPE_PURCHASE,
                'buyer_name' => $buyer['buyer_name'],
                'buyer_email' => $buyer['buyer_email'],
                'total_cents' => $quote['total_centavos'],
                'status' => PaymentStatus::PENDING,
            ]);

            foreach ($quote['itens'] as $line) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['produto_id'],
                    'quantity' => $line['quantidade'],
                    'unit_price_cents' => $line['preco_unitario_centavos'],
                ]);
            }

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => PaymentStatus::PENDING,
                'source' => 'criacao',
                'created_at' => now(),
            ]);

            return $order;
        });
    }

    public function createDonation(array $donor, Organization $organization, int $amountCents): Order
    {
        $min = (int) config('store.donation_min_cents');
        $max = (int) config('store.donation_max_cents');
        if (! $organization->active) {
            throw ValidationException::withMessages(['ong' => 'Esta ONG não está recebendo doações.']);
        }
        if ($amountCents < $min || $amountCents > $max) {
            throw ValidationException::withMessages(['valor' => 'Valor de doação fora do permitido.']);
        }

        return DB::transaction(function () use ($donor, $organization, $amountCents) {
            $order = Order::create([
                'public_id' => (string) Str::uuid(),
                'type' => Order::TYPE_DONATION,
                'organization_id' => $organization->id,
                'buyer_name' => $donor['buyer_name'],
                'buyer_email' => $donor['buyer_email'],
                'total_cents' => $amountCents,
                'status' => PaymentStatus::PENDING,
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => PaymentStatus::PENDING,
                'source' => 'criacao',
                'created_at' => now(),
            ]);

            return $order;
        });
    }
}
