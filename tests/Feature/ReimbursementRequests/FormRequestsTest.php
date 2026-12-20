<?php

use App\Http\Requests\ReimbursementRequests\SaveDraftRequest;
use App\Http\Requests\ReimbursementRequests\SubmitRequestRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as LaravelValidator;

function frIdentification(array $overrides = []): array
{
    return array_merge([
        'requester_name' => 'Maria Souza',
        'cpf' => '529.982.247-25',
        'email' => 'maria@example.com',
        'department' => 'Financeiro',
        'justification' => 'Viagem a trabalho para reunião comercial.',
    ], $overrides);
}

function frExpense(array $overrides = []): array
{
    return array_merge([
        'category' => 'food',
        'description' => 'Almoço de negócios',
        'spent_on' => '2026-12-10',
        'amount' => '150,00',
        'receipt_number' => 'REC-001',
        'notes' => 'Observação da despesa',
    ], $overrides);
}

function frValidate(FormRequest $request, array $data): LaravelValidator
{
    $request->merge($data);

    return Validator::make($data, $request->rules(), $request->messages(), $request->attributes());
}

test('Form Requests autorizam por padrão e expõem rules testáveis', function () {
    $draft = new SaveDraftRequest;
    $submit = new SubmitRequestRequest;

    expect($draft->authorize())->toBeTrue()
        ->and($submit->authorize())->toBeTrue()
        ->and($draft->rules())->toBeArray()
        ->and($submit->rules())->toBeArray();
});

dataset('payloads válidos de rascunho', [
    'sem despesas' => [frIdentification()],
    'despesas vazias' => [frIdentification(['expenses' => []])],
    'despesas nulas' => [frIdentification(['expenses' => null])],
    'com despesa completa' => [frIdentification(['expenses' => [frExpense()]])],
    'com despesa com prefixo R$' => [frIdentification(['expenses' => [frExpense(['amount' => 'R$ 150,00'])]])],
    'com despesa sem observações' => [frIdentification(['expenses' => [frExpense(['notes' => null])]])],
]);

test('SaveDraftRequest aceita identificação válida e despesas opcionais', function (array $data) {
    $validator = frValidate(new SaveDraftRequest, $data);

    expect($validator->errors()->all())->toBe([])
        ->and($validator->passes())->toBeTrue();
})->with('payloads válidos de rascunho');

test('SaveDraftRequest aceita etapa opcional do wizard entre 1 e 3', function () {
    foreach ([1, 2, '1', '2'] as $step) {
        foreach ([frIdentification(['step' => $step]), frIdentification(['step' => $step, 'expenses' => []]), frIdentification(['step' => $step, 'expenses' => null])] as $payload) {
            expect(frValidate(new SaveDraftRequest, $payload)->passes())->toBeTrue();
        }
    }

    foreach ([frIdentification(['step' => 3]), frIdentification(['step' => '3', 'expenses' => []]), frIdentification(['step' => 3, 'expenses' => null])] as $payload) {
        $validator = frValidate(new SaveDraftRequest, $payload);

        expect($validator->fails())->toBeTrue()
            ->and($validator->errors()->first('expenses'))->toBe('O campo despesas é obrigatório.');
    }

    foreach ([3, '3'] as $step) {
        $validator = frValidate(new SaveDraftRequest, frIdentification([
            'step' => $step,
            'expenses' => [frExpense()],
        ]));

        expect($validator->errors()->all())->toBe([])
            ->and($validator->passes())->toBeTrue();
    }

    $invalidRange = frValidate(new SaveDraftRequest, frIdentification(['step' => 4]));
    $invalidType = frValidate(new SaveDraftRequest, frIdentification(['step' => 'abc']));

    expect($invalidRange->errors()->first('step'))->toBe('O campo etapa deve estar entre 1 e 3.')
        ->and($invalidType->errors()->first('step'))->toBe('O campo etapa deve ser um número inteiro.');
});

test('SaveDraftRequest na etapa 3 valida despesas e exige ao menos uma válida', function () {
    $emptyList = frValidate(new SaveDraftRequest, frIdentification(['step' => 3, 'expenses' => []]));
    $missingExpenses = frValidate(new SaveDraftRequest, frIdentification(['step' => 3]));
    $invalidExpense = frValidate(new SaveDraftRequest, frIdentification([
        'step' => 3,
        'expenses' => [frExpense(['receipt_number' => null])],
    ]));
    $notList = frValidate(new SaveDraftRequest, frIdentification([
        'step' => 3,
        'expenses' => 'nao-e-lista',
    ]));

    expect($emptyList->errors()->first('expenses'))->toBe('O campo despesas é obrigatório.')
        ->and($missingExpenses->errors()->first('expenses'))->toBe('O campo despesas é obrigatório.')
        ->and($invalidExpense->errors()->first('expenses.0.receipt_number'))->toBe('O campo número do comprovante é obrigatório.')
        ->and($notList->errors()->first('expenses'))->toBe('O campo despesas deve ser uma lista.');
});

test('SaveDraftRequest exige todos os campos de identificação', function () {
    $validator = frValidate(new SaveDraftRequest, []);
    $errors = $validator->errors();

    expect($errors->first('requester_name'))->toBe('O campo nome do solicitante é obrigatório.')
        ->and($errors->first('cpf'))->toBe('O campo CPF é obrigatório.')
        ->and($errors->first('email'))->toBe('O campo e-mail é obrigatório.')
        ->and($errors->first('department'))->toBe('O campo departamento é obrigatório.')
        ->and($errors->first('justification'))->toBe('O campo justificativa é obrigatório.');
});

test('SaveDraftRequest valida limites e formato de e-mail com mensagens pt-BR', function () {
    $validator = frValidate(new SaveDraftRequest, frIdentification([
        'requester_name' => str_repeat('a', 256),
        'email' => 'email-invalido',
        'department' => str_repeat('b', 256),
        'justification' => str_repeat('c', 2001),
    ]));

    $errors = $validator->errors();

    expect($errors->first('requester_name'))->toBe('O campo nome do solicitante não pode ter mais de 255 caracteres.')
        ->and($errors->first('email'))->toBe('O campo e-mail deve ser um endereço de e-mail válido.')
        ->and($errors->first('department'))->toBe('O campo departamento não pode ter mais de 255 caracteres.')
        ->and($errors->first('justification'))->toBe('O campo justificativa não pode ter mais de 2000 caracteres.');
});

test('SaveDraftRequest rejeita CPF inválido com mensagem pt-BR', function (mixed $cpf, string $message) {
    $validator = frValidate(new SaveDraftRequest, frIdentification(['cpf' => $cpf]));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('cpf'))->toBe($message);
})->with([
    'dígito verificador inválido' => ['529.982.247-24', 'O campo CPF não é um CPF válido.'],
    'sequência repetida' => ['111.111.111-11', 'O campo CPF não é um CPF válido.'],
    'cpf sem máscara' => ['52998224725', 'O formato do campo CPF é inválido.'],
    'letras após os dígitos' => ['52998224725abc', 'O formato do campo CPF é inválido.'],
    'espaços nas bordas' => [' 529.982.247-25 ', 'O formato do campo CPF é inválido.'],
    'separador inválido' => ['529.982.247/25', 'O formato do campo CPF é inválido.'],
    'tamanho inválido' => ['123', 'O formato do campo CPF é inválido.'],
    'array' => [['52998224725'], 'O campo CPF deve ser um texto.'],
    'inteiro' => [52998224725, 'O campo CPF deve ser um texto.'],
]);

test('SaveDraftRequest exige despesa completa e válida quando informada', function (array $expenseOverrides, string $field, string $message) {
    $validator = frValidate(new SaveDraftRequest, frIdentification([
        'expenses' => [array_merge(frExpense(), $expenseOverrides)],
    ]));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first($field))->toBe($message);
})->with([
    'categoria ausente' => [['category' => null], 'expenses.0.category', 'O campo categoria é obrigatório.'],
    'categoria inexistente' => [['category' => 'inexistente'], 'expenses.0.category', 'O valor selecionado para categoria é inválido.'],
    'descrição ausente' => [['description' => null], 'expenses.0.description', 'O campo descrição é obrigatório.'],
    'descrição longa' => [['description' => str_repeat('a', 256)], 'expenses.0.description', 'O campo descrição não pode ter mais de 255 caracteres.'],
    'data em formato inválido' => [['spent_on' => '10/12/2026'], 'expenses.0.spent_on', 'O campo data da despesa deve corresponder ao formato Y-m-d.'],
    'data ausente' => [['spent_on' => null], 'expenses.0.spent_on', 'O campo data da despesa é obrigatório.'],
    'valor zero' => [['amount' => '0,00'], 'expenses.0.amount', 'O campo valor deve ser maior que zero.'],
    'valor negativo' => [['amount' => '-10,00'], 'expenses.0.amount', 'O campo valor deve ser maior que zero.'],
    'valor formato americano' => [['amount' => '1,234.56'], 'expenses.0.amount', 'O campo valor deve estar no formato 1.234,56.'],
    'valor sem máscara inteiro' => [['amount' => '150'], 'expenses.0.amount', 'O campo valor deve estar no formato 1.234,56.'],
    'valor sem máscara sem milhar' => [['amount' => '1234'], 'expenses.0.amount', 'O campo valor deve estar no formato 1.234,56.'],
    'valor sem duas casas decimais' => [['amount' => '150,5'], 'expenses.0.amount', 'O campo valor deve estar no formato 1.234,56.'],
    'valor acima do limite' => [['amount' => '1.000.000.000,01'], 'expenses.0.amount', 'O campo valor não pode ultrapassar R$ 1.000.000.000,00.'],
    'valor vazio' => [['amount' => ''], 'expenses.0.amount', 'O campo valor é obrigatório.'],
    'valor ausente' => [['amount' => null], 'expenses.0.amount', 'O campo valor é obrigatório.'],
    'valor inteiro php' => [['amount' => 150], 'expenses.0.amount', 'O campo valor deve ser um texto.'],
    'comprovante ausente' => [['receipt_number' => null], 'expenses.0.receipt_number', 'O campo número do comprovante é obrigatório.'],
    'comprovante longo' => [['receipt_number' => str_repeat('R', 256)], 'expenses.0.receipt_number', 'O campo número do comprovante não pode ter mais de 255 caracteres.'],
    'observações longas' => [['notes' => str_repeat('n', 1001)], 'expenses.0.notes', 'O campo observações não pode ter mais de 1000 caracteres.'],
]);

test('SaveDraftRequest rejeita expenses que não sejam lista de objetos', function (mixed $expenses) {
    $validator = frValidate(new SaveDraftRequest, frIdentification(['expenses' => $expenses]));

    expect($validator->fails())->toBeTrue();
})->with([
    'texto' => ['nao-e-lista'],
    'item escalar' => [['nao-e-objeto']],
    'item lista vazia' => [[[]]],
]);

test('SubmitRequestRequest exige ao menos uma despesa e informa mensagens pt-BR', function () {
    $missing = frValidate(new SubmitRequestRequest, frIdentification());
    $empty = frValidate(new SubmitRequestRequest, frIdentification(['expenses' => []]));

    expect($missing->fails())->toBeTrue()
        ->and($missing->errors()->first('expenses'))->toBe('O campo despesas é obrigatório.')
        ->and($empty->fails())->toBeTrue()
        ->and($empty->errors()->first('expenses'))->toBe('O campo despesas é obrigatório.');
});

test('SubmitRequestRequest exige identificação válida', function () {
    $validator = frValidate(new SubmitRequestRequest, [
        'cpf' => '111.111.111-11',
        'email' => 'invalido',
        'expenses' => [frExpense()],
    ]);
    $errors = $validator->errors();

    expect($errors->first('requester_name'))->toBe('O campo nome do solicitante é obrigatório.')
        ->and($errors->first('cpf'))->toBe('O campo CPF não é um CPF válido.')
        ->and($errors->first('email'))->toBe('O campo e-mail deve ser um endereço de e-mail válido.')
        ->and($errors->first('department'))->toBe('O campo departamento é obrigatório.')
        ->and($errors->first('justification'))->toBe('O campo justificativa é obrigatório.');
});

test('SubmitRequestRequest exige todos os campos obrigatórios de cada despesa', function (array $expenseOverrides, string $field, string $message) {
    $validator = frValidate(new SubmitRequestRequest, frIdentification([
        'expenses' => [array_merge(frExpense(), $expenseOverrides)],
    ]));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first($field))->toBe($message);
})->with([
    'categoria ausente' => [['category' => null], 'expenses.0.category', 'O campo categoria é obrigatório.'],
    'descrição ausente' => [['description' => null], 'expenses.0.description', 'O campo descrição é obrigatório.'],
    'data ausente' => [['spent_on' => null], 'expenses.0.spent_on', 'O campo data da despesa é obrigatório.'],
    'data em formato inválido' => [['spent_on' => '2026-12-10 10:00:00'], 'expenses.0.spent_on', 'O campo data da despesa deve corresponder ao formato Y-m-d.'],
    'valor ausente' => [['amount' => null], 'expenses.0.amount', 'O campo valor é obrigatório.'],
    'valor inválido' => [['amount' => 'abc'], 'expenses.0.amount', 'O campo valor deve estar no formato 1.234,56.'],
    'valor sem máscara' => [['amount' => '150'], 'expenses.0.amount', 'O campo valor deve estar no formato 1.234,56.'],
    'comprovante ausente' => [['receipt_number' => null], 'expenses.0.receipt_number', 'O campo número do comprovante é obrigatório.'],
]);

test('SubmitRequestRequest aceita despesa sem observações e despesas estruturalmente válidas que serão analisadas no RF04', function () {
    $validator = frValidate(new SubmitRequestRequest, frIdentification([
        'expenses' => [
            frExpense(['amount' => '700,00', 'receipt_number' => 'REC-001', 'notes' => null]),
            frExpense(['spent_on' => '2099-12-31', 'receipt_number' => 'REC-002']),
            frExpense(['receipt_number' => 'REC-DUP']),
            frExpense(['receipt_number' => 'REC-DUP']),
        ],
    ]));

    expect($validator->errors()->all())->toBe([])
        ->and($validator->passes())->toBeTrue();
});
