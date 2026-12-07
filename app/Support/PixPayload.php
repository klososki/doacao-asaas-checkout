<?php

namespace App\Support;

final class PixPayload
{
    public const ORIGIN_SIMULATED = 'simulado';
    public const ORIGIN_API = 'api';
    public const ORIGIN_INVALID = 'invalido';

    public static function inspect(string $payload): array
    {
        $payload = trim($payload);

        if (str_starts_with($payload, 'PIX-SIMULADO-')) {
            return [
                'origem' => self::ORIGIN_SIMULATED,
                'valido' => false,
                'resumo' => 'Pix falso, gerado pelo simulador. Não pode ser pago em nenhum banco.',
                'detalhes' => ['Formato' => 'Texto do simulador (não é BR Code)'],
            ];
        }

        $fields = self::parse($payload);
        $crcOk = self::crcMatches($payload);
        $gui = isset($fields['26']) ? (self::parse($fields['26'])['00'] ?? null) : null;

        if ($fields === null || ($fields['00'] ?? null) !== '01' || ! $crcOk || strtolower((string) $gui) !== 'br.gov.bcb.pix') {
            return [
                'origem' => self::ORIGIN_INVALID,
                'valido' => false,
                'resumo' => 'O código não é um BR Code Pix válido.',
                'detalhes' => [
                    'Estrutura EMV' => $fields === null ? 'inválida' : 'ok',
                    'CRC16' => $crcOk ? 'ok' : 'não confere',
                    'Domínio Pix' => $gui ?: 'ausente',
                ],
            ];
        }

        $details = ['Padrão' => 'BR Code (EMV)', 'CRC16' => 'confere', 'Domínio' => $gui];
        if (isset($fields['54'])) {
            $details['Valor'] = 'R$ '.number_format((float) $fields['54'], 2, ',', '.');
        }
        if (isset($fields['59'])) {
            $details['Recebedor'] = $fields['59'];
        }
        if (isset($fields['60'])) {
            $details['Cidade'] = $fields['60'];
        }
        $details['Tipo'] = ($fields['01'] ?? null) === '12' ? 'Dinâmico (uso único)' : 'Estático';

        return [
            'origem' => self::ORIGIN_API,
            'valido' => true,
            'resumo' => 'Pix real devolvido pela API do provedor (BR Code válido).',
            'detalhes' => $details,
        ];
    }

    private static function parse(string $data): ?array
    {
        $fields = [];
        $i = 0;
        $length = strlen($data);
        while ($i < $length) {
            if ($i + 4 > $length || ! ctype_digit(substr($data, $i, 4))) {
                return null;
            }
            $id = substr($data, $i, 2);
            $size = (int) substr($data, $i + 2, 2);
            if ($i + 4 + $size > $length) {
                return null;
            }
            $fields[$id] = substr($data, $i + 4, $size);
            $i += 4 + $size;
        }

        return $fields === [] ? null : $fields;
    }

    private static function crcMatches(string $payload): bool
    {
        if (strlen($payload) < 8 || substr($payload, -8, 4) !== '6304') {
            return false;
        }

        return strtoupper(substr($payload, -4)) === self::crc16(substr($payload, 0, -4));
    }

    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
