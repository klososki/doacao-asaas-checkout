<?php

namespace App\Models;

use App\Support\PixPayload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'provider', 'external_id', 'method', 'amount_cents', 'status', 'provider_status',
        'status_detail', 'checkout_url', 'pix_payload', 'pix_qr_image', 'split_wallet_id', 'due_date',
        'processed_at', 'paid_at', 'synced_at',
    ];

    protected $casts = [
        'amount_cents' => 'integer',
        'due_date' => 'date',
        'processed_at' => 'datetime',
        'paid_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }

    public function isSimulated(): bool
    {
        return $this->provider === 'simulated';
    }

    public function pixInspection(): ?array
    {
        return $this->pix_payload ? PixPayload::inspect($this->pix_payload) : null;
    }

    public function methodLabel(): string
    {
        return ['pix' => 'Pix', 'card' => 'Cartão de crédito'][$this->method] ?? (string) $this->method;
    }

    public function toPublicArray(): array
    {
        $pix = $this->pixInspection();

        return [
            'provedor' => $this->provider,
            'id_externo' => $this->external_id,
            'metodo' => $this->method,
            'valor_centavos' => $this->amount_cents,
            'status' => $this->status,
            'status_provedor' => $this->provider_status,
            'detalhe' => $this->status_detail,
            'vencimento' => $this->due_date?->toDateString(),
            'pago_em' => $this->paid_at?->toIso8601String(),
            'repasse_carteira' => $this->split_wallet_id,
            'checkout_url' => $this->checkout_url,
            'pix_copia_cola' => $this->pix_payload,
            'pix_qr_image' => $this->pix_qr_image,
            'pix_origem' => $pix['origem'] ?? null,
        ];
    }
}
