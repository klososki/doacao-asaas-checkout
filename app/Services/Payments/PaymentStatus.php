<?php

namespace App\Services\Payments;

final class PaymentStatus
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';

    private const TRANSITIONS = [
        self::PENDING => [self::APPROVED, self::REJECTED, self::EXPIRED, self::CANCELLED],
        self::REJECTED => [self::APPROVED, self::EXPIRED, self::CANCELLED],
        self::EXPIRED => [self::APPROVED, self::CANCELLED],
        self::APPROVED => [self::CANCELLED],
        self::CANCELLED => [],
    ];

    private const LABELS = [
        self::PENDING => 'Pendente',
        self::APPROVED => 'Aprovado',
        self::REJECTED => 'Recusado',
        self::EXPIRED => 'Expirado',
        self::CANCELLED => 'Cancelado',
    ];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function detail(string $status, string $source): string
    {
        $origin = ['webhook' => 'aviso do provedor (webhook)', 'consulta' => 'consulta ao provedor'][$source] ?? $source;

        return match ($status) {
            self::APPROVED => "Pagamento confirmado por {$origin}",
            self::REJECTED => "Pagamento recusado, informado por {$origin}",
            self::EXPIRED => "Cobrança vencida, informada por {$origin}",
            self::CANCELLED => "Cobrança cancelada, informada por {$origin}",
            default => "Aguardando pagamento ({$origin})",
        };
    }

    public static function source(string $source): string
    {
        return ['criacao' => 'criação do pedido', 'webhook' => 'webhook', 'consulta' => 'consulta ao provedor'][$source] ?? $source;
    }

    public static function badge(string $status): string
    {
        return match ($status) {
            self::APPROVED => 'success',
            self::PENDING => 'warning',
            self::REJECTED, self::CANCELLED => 'danger',
            default => 'secondary',
        };
    }
}
