<?php

namespace Tests\Unit;

use App\Rules\Cpf;
use App\Services\Payments\PaymentStatus;
use PHPUnit\Framework\TestCase;

class PaymentRulesTest extends TestCase
{
    public function test_cpf_aceita_valido_e_rejeita_invalidos(): void
    {
        $this->assertTrue(Cpf::isValid('529.982.247-25'));
        foreach (['529.982.247-24', '111.111.111-11', '123', ''] as $cpf) {
            $this->assertFalse(Cpf::isValid($cpf));
        }
    }

    public function test_status_impede_regressao(): void
    {
        $this->assertTrue(PaymentStatus::canTransition('pending', 'approved'));
        $this->assertTrue(PaymentStatus::canTransition('expired', 'approved'));
        $this->assertFalse(PaymentStatus::canTransition('approved', 'pending'));
        $this->assertFalse(PaymentStatus::canTransition('approved', 'rejected'));
        $this->assertFalse(PaymentStatus::canTransition('cancelled', 'approved'));
    }
}
