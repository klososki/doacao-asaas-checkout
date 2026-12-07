<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const TYPE_PURCHASE = 'compra';
    public const TYPE_DONATION = 'doacao';

    protected $fillable = [
        'public_id', 'type', 'organization_id', 'buyer_name', 'buyer_email', 'total_cents', 'status',
    ];

    protected $casts = ['total_cents' => 'integer'];

    protected $attributes = ['type' => self::TYPE_PURCHASE];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function isDonation(): bool
    {
        return $this->type === self::TYPE_DONATION;
    }

    public function toPublicArray(): array
    {
        $this->loadMissing(['items.product', 'payments', 'statusHistories', 'organization']);
        $payment = $this->payments->last();

        return [
            'id' => $this->public_id,
            'tipo' => $this->type,
            'ong' => $this->organization ? ['id' => $this->organization->id, 'nome' => $this->organization->name] : null,
            'comprador' => $this->buyer_name,
            'status' => $this->status,
            'total_centavos' => $this->total_cents,
            'itens' => $this->items->map(fn ($item) => [
                'produto_id' => $item->product_id,
                'nome' => $item->product->name,
                'quantidade' => $item->quantity,
                'preco_unitario_centavos' => $item->unit_price_cents,
                'subtotal_centavos' => $item->quantity * $item->unit_price_cents,
            ])->values(),
            'pagamento' => $payment?->toPublicArray(),
            'historico' => $this->statusHistories->map(fn ($h) => [
                'de' => $h->from_status,
                'para' => $h->to_status,
                'origem' => $h->source,
                'em' => $h->created_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
