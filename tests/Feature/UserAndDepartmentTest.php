<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserAndDepartmentTest extends TestCase
{
    use RefreshDatabase;

    private function validUser(array $override = []): array
    {
        return $override + [
            'name' => 'Ana Souza', 'email' => 'ana@example.com',
            'cpf' => '529.982.247-25', 'password' => 'senha-forte-123',
        ];
    }

    // ------------------------------------------------------------ usuários (API)

    public function test_cria_usuario_com_senha_criptografada_e_sem_expor_cpf(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->postJson('/users', $this->validUser())->assertCreated();

        $response->assertJsonMissingPath('cpf')->assertJsonMissingPath('password');
        $user = User::where('email', 'ana@example.com')->first();
        $this->assertSame('52998224725', $user->cpf, 'CPF gravado só com dígitos');
        $this->assertTrue(Hash::check('senha-forte-123', $user->password));
        $this->assertNotSame('senha-forte-123', $user->password);
    }

    public function test_cpf_nunca_aparece_nas_respostas(): void
    {
        $user = User::factory()->create(['cpf' => '52998224725']);
        $this->actingAs($user);

        $this->getJson("/users/{$user->id}")->assertOk()->assertJsonMissingPath('cpf');
        $this->getJson('/users')->assertOk()->assertJsonMissingPath('0.cpf');
        $this->getJson('/users?perPage=5')->assertOk()->assertJsonMissingPath('data.0.cpf');
        $this->putJson("/users/{$user->id}", ['name' => 'Novo'])->assertOk()->assertJsonMissingPath('cpf');
    }

    public function test_cria_usuario_exige_senha(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/users', $this->validUser(['password' => null]))->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/users', $this->validUser(['password' => '123']))->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
    }

    public function test_cria_usuario_recusa_cpf_invalido_e_duplicado(): void
    {
        $this->actingAs(User::factory()->create());
        User::factory()->create(['cpf' => '52998224725']);

        $this->postJson('/users', $this->validUser(['cpf' => '111.111.111-11']))->assertStatus(422)->assertJsonValidationErrors(['cpf']);
        $this->postJson('/users', $this->validUser(['cpf' => '529.982.247-25']))->assertStatus(422)->assertJsonValidationErrors(['cpf']);
    }

    public function test_usuario_altera_a_propria_senha(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->putJson("/users/{$user->id}", ['password' => 'outra-senha-123'])->assertOk();

        $this->assertTrue(Hash::check('outra-senha-123', $user->fresh()->password));
        $this->putJson("/users/{$user->id}", ['password' => 'abc'])->assertStatus(422);
    }

    public function test_usuario_nao_acessa_nem_altera_outro_usuario(): void
    {
        $other = User::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->getJson("/users/{$other->id}")->assertForbidden();
        $this->putJson("/users/{$other->id}", ['name' => 'Invasor'])->assertForbidden();
        $this->deleteJson("/users/{$other->id}")->assertForbidden();
        $this->assertNotSame('Invasor', $other->fresh()->name);
    }

    public function test_rotas_de_usuario_exigem_login(): void
    {
        $this->getJson('/users')->assertUnauthorized();
        $this->postJson('/users', $this->validUser())->assertUnauthorized();
    }

    // ------------------------------------------------------------ cadastro (Breeze)

    private function register(array $data)
    {
        $data += ['name' => 'Test User', 'email' => 'test@example.com', 'cpf' => '529.982.247-25',
            'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123'];
        $component = Volt::test('pages.auth.register');
        foreach ($data as $key => $value) {
            $component->set($key, $value);
        }

        return $component->call('register');
    }

    public function test_cadastro_grava_cpf_somente_com_digitos(): void
    {
        $this->register(['cpf' => '529.982.247-25'])->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('users', ['email' => 'test@example.com', 'cpf' => '52998224725']);
        $this->assertAuthenticated();
    }

    public function test_cadastro_exige_cpf(): void
    {
        $this->register(['cpf' => ''])->assertHasErrors(['cpf' => 'required']);
        $this->assertGuest();
    }

    public function test_cadastro_recusa_cpf_invalido(): void
    {
        $this->register(['cpf' => '123.456.789-00'])->assertHasErrors(['cpf']);
        $this->register(['cpf' => '111.111.111-11'])->assertHasErrors(['cpf']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_cadastro_recusa_cpf_ja_cadastrado_mesmo_com_mascara_diferente(): void
    {
        User::factory()->create(['cpf' => '52998224725']);

        $this->register(['cpf' => '529.982.247-25', 'email' => 'novo@example.com'])->assertHasErrors(['cpf']);
        $this->register(['cpf' => '52998224725', 'email' => 'novo@example.com'])->assertHasErrors(['cpf']);
    }

    public function test_tela_de_cadastro_tem_o_campo_cpf(): void
    {
        $this->get('/register')->assertOk()->assertSee('CPF');
    }

    // ------------------------------------------------------------ departamentos

    public function test_crud_de_departamento(): void
    {
        $this->actingAs(User::factory()->create());

        $id = $this->postJson('/departments', ['name' => 'Tecnologia'])->assertCreated()->json('id');
        $this->getJson("/departments/{$id}")->assertOk()->assertJsonPath('name', 'Tecnologia');
        $this->putJson("/departments/{$id}", ['name' => 'TI'])->assertOk()->assertJsonPath('name', 'TI');
        $this->getJson('/departments')->assertOk()->assertJsonCount(1);
        $this->deleteJson("/departments/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('departments', ['id' => $id]);
    }

    public function test_departamento_valida_nome(): void
    {
        $this->actingAs(User::factory()->create());
        Department::create(['name' => 'TI']);

        $this->postJson('/departments', [])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->postJson('/departments', ['name' => 'TI'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->postJson('/departments', ['name' => str_repeat('a', 256)])->assertStatus(422);
    }

    public function test_filtra_departamentos_por_nome(): void
    {
        $this->actingAs(User::factory()->create());
        Department::create(['name' => 'Tecnologia']);
        Department::create(['name' => 'Financeiro']);

        $this->getJson('/departments?name=Tec')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Tecnologia');
    }

    public function test_departamento_com_solicitacao_nao_e_excluido(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $dept = Department::create(['name' => 'TI']);
        \App\Models\ReimbursementRequest::create(['user_id' => $user->id, 'department_id' => $dept->id]);

        $this->deleteJson("/departments/{$dept->id}")->assertStatus(409);
        $this->assertDatabaseHas('departments', ['id' => $dept->id]);
    }
}
