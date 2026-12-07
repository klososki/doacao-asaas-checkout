<?php

namespace Tests\Unit;

use App\Support\LogReader;
use App\Support\PixPayload;
use App\Testing\CheckoutScenarios;
use PHPUnit\Framework\TestCase;

class PixPayloadTest extends TestCase
{
    public function test_crc16_ccitt(): void
    {
        $this->assertSame('29B1', PixPayload::crc16('123456789'));
    }

    public function test_reconhece_br_code_real(): void
    {
        $info = PixPayload::inspect(CheckoutScenarios::SAMPLE_BR_CODE);
        $this->assertSame(PixPayload::ORIGIN_API, $info['origem']);
        $this->assertTrue($info['valido']);
        $this->assertSame('Fulano de Tal', $info['detalhes']['Recebedor']);
    }

    public function test_identifica_pix_falso_e_adulterado(): void
    {
        $this->assertSame(PixPayload::ORIGIN_SIMULATED, PixPayload::inspect('PIX-SIMULADO-SEM-VALOR-SIM-ABC')['origem']);
        $this->assertSame(PixPayload::ORIGIN_INVALID, PixPayload::inspect(substr(CheckoutScenarios::SAMPLE_BR_CODE, 0, -1).'0')['origem']);
        $this->assertSame(PixPayload::ORIGIN_INVALID, PixPayload::inspect('qualquer coisa')['origem']);
    }

    public function test_leitor_de_logs(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        file_put_contents($file, implode("\n", [
            '[2026-12-07 10:00:00] local.INFO: Cobrança criada {"order":"abc"} ',
            '[2026-12-07 10:00:01] local.ERROR: Falhou {"exception":"x"}',
            '#0 stack trace',
            '#1 {main}',
            '[2026-12-07 10:00:02] local.WARNING: Webhook não autenticado  ',
        ])."\n");

        $entries = LogReader::tail(10, $file);
        unlink($file);

        $this->assertCount(3, $entries);
        $this->assertSame('warning', $entries[0]['nivel']);
        $this->assertSame('Falhou', $entries[1]['mensagem']);
        $this->assertSame('{"order":"abc"}', $entries[2]['contexto']);
    }
}
