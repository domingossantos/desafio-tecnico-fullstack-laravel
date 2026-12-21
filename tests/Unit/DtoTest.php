<?php

namespace Tests\Unit;

use App\DTOs\DepartmentDTO;
use App\DTOs\ExpenseDTO;
use App\DTOs\ReimbursementDTO;
use App\DTOs\UserDTO;
use PHPUnit\Framework\TestCase;

class DtoTest extends TestCase
{
    public function test_campos_ausentes_viram_null(): void
    {
        foreach ([UserDTO::class, DepartmentDTO::class, ExpenseDTO::class, ReimbursementDTO::class] as $class) {
            $dto = $class::fromArray([]);

            $this->assertSame([], array_filter($dto->toArray(), fn ($v) => $v !== null), $class);
            $this->assertNull($dto->perPage, $class);
        }
    }

    public function test_user_dto_carrega_senha_e_cpf(): void
    {
        $dto = UserDTO::fromArray(['name' => 'Ana', 'email' => 'a@a.com', 'cpf' => '00000000191', 'password' => 'segredo123']);

        $this->assertSame('00000000191', $dto->cpf, 'CPF é string: não perde zeros à esquerda');
        $this->assertSame('segredo123', $dto->toArray()['password']);
    }

    public function test_dto_ignora_chaves_desconhecidas(): void
    {
        $dto = ReimbursementDTO::fromArray(['justification' => 'x', 'campo_inventado' => 'y', 'id' => 99]);

        $this->assertSame(['justification' => 'x'], array_filter($dto->toArray(), fn ($v) => $v !== null));
    }

    public function test_dto_aceita_valores_crus_de_query_string_sem_estourar(): void
    {
        // A validação acontece depois do DTO: valores inválidos não podem quebrar a construção.
        $dto = ReimbursementDTO::fromArray(['perPage' => 'abc', 'created_at' => 'ontem', 'updated_at' => ['x', 'y']]);
        $this->assertSame('abc', $dto->perPage);
        $this->assertSame('ontem', $dto->created_at);

        $user = UserDTO::fromArray(['perPage' => '10', 'created_at' => 'ontem']);
        $this->assertSame('10', $user->perPage);

        $this->assertSame('x', DepartmentDTO::fromArray(['perPage' => 'x'])->perPage);
        $this->assertSame('x', ExpenseDTO::fromArray(['perPage' => 'x', 'created_at' => 'z'])->perPage);
    }

    public function test_dto_e_imutavel(): void
    {
        $dto = DepartmentDTO::fromArray(['name' => 'TI']);

        $this->expectException(\Error::class);
        $dto->name = 'Outro';
    }

    public function test_expense_dto_to_array_traz_os_campos_da_despesa(): void
    {
        $dto = ExpenseDTO::fromArray([
            'reimbursement_request_id' => 3, 'category' => 'A', 'description' => 'B',
            'expense_date' => '2026-12-01', 'amount' => '10.50', 'receipt_number' => 'N1', 'notes' => 'n',
        ]);

        $this->assertSame([
            'reimbursement_request_id' => 3, 'category' => 'A', 'description' => 'B',
            'expense_date' => '2026-12-01', 'amount' => '10.50', 'receipt_number' => 'N1', 'notes' => 'n',
        ], $dto->toArray());
    }
}
