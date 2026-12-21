<?php

namespace Tests\Unit;

use App\Enums\AttemptStatus;
use App\Enums\ExpenseStatus;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use PHPUnit\Framework\TestCase;

class EnumsTest extends TestCase
{
    public function test_status_da_solicitacao_segue_o_rf05(): void
    {
        $this->assertSame(
            ['draft', 'pending', 'processing', 'processed', 'failed'],
            array_map(fn ($c) => $c->value, RequestStatus::cases())
        );
        $this->assertCount(5, RequestStatus::toArray());
    }

    public function test_status_da_despesa(): void
    {
        $this->assertSame(['pending', 'approved', 'rejected'], array_map(fn ($c) => $c->value, ExpenseStatus::cases()));
    }

    public function test_motivos_de_reprovacao_tem_descricao_para_cada_caso(): void
    {
        foreach (RejectionReason::cases() as $reason) {
            $this->assertNotSame('', $reason->description(), $reason->name);
        }
        $this->assertSame(
            ['amount_exceeded', 'future_date', 'duplicate_receipt'],
            array_map(fn ($c) => $c->value, RejectionReason::cases())
        );
    }

    public function test_tentativas_tem_rotulo(): void
    {
        foreach (AttemptStatus::cases() as $status) {
            $this->assertNotSame('', $status->label());
        }
        $this->assertCount(3, AttemptStatus::cases());
    }

    public function test_valores_do_banco_viram_enum(): void
    {
        $this->assertSame(RequestStatus::FAILED, RequestStatus::from('failed'));
        $this->assertNull(RequestStatus::tryFrom('inexistente'));
    }
}
