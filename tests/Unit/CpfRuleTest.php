<?php

namespace Tests\Unit;

use App\Rules\CpfRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CpfRuleTest extends TestCase
{
    #[DataProvider('validos')]
    public function test_aceita_cpf_valido(string $cpf): void
    {
        $this->assertTrue(CpfRule::isValid($cpf));
    }

    public static function validos(): array
    {
        return [
            'sem máscara' => ['52998224725'],
            'com máscara' => ['529.982.247-25'],
            'outro válido' => ['11144477735'],
            'dígito verificador zero' => ['00000000191'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_recusa_cpf_invalido(string $cpf): void
    {
        $this->assertFalse(CpfRule::isValid($cpf));
    }

    public static function invalidos(): array
    {
        return [
            'dígito errado' => ['52998224724'],
            'segundo dígito errado' => ['52998224726'],
            'curto' => ['5299822472'],
            'longo' => ['529982247250'],
            'vazio' => [''],
            'letras' => ['abcdefghijk'],
            'sequência repetida 0' => ['00000000000'],
            'sequência repetida 1' => ['111.111.111-11'],
            'sequência repetida 9' => ['99999999999'],
        ];
    }

    public function test_regra_falha_com_mensagem_e_valor_nao_string(): void
    {
        $failures = [];
        $rule = new CpfRule();
        $rule->validate('cpf', '123', function (string $message) use (&$failures) { $failures[] = $message; });
        $rule->validate('cpf', 52998224725, function (string $message) use (&$failures) { $failures[] = $message; });

        $this->assertCount(2, $failures);
        $this->assertStringContainsString('CPF', $failures[0]);
    }
}
