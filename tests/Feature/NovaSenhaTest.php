<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Senha de emergência pelo terminal do servidor (pista1:nova-senha). */
class NovaSenhaTest extends TestCase
{
    use RefreshDatabase;

    public function test_troca_a_senha_e_reativa_o_acesso(): void
    {
        $u = User::create(['name' => 'Sócio A', 'email' => 'a@oficina.test', 'password' => 'antiga123', 'role' => 'master', 'active' => false]);

        $this->artisan('pista1:nova-senha', ['email' => 'a@oficina.test'])
            ->expectsQuestion('Nova senha para Sócio A (mín. 8, com letras e números)', 'novaSenha99')
            ->expectsQuestion('Repita a nova senha', 'novaSenha99')
            ->assertSuccessful();

        $u->refresh();
        $this->assertTrue(Hash::check('novaSenha99', $u->password));
        $this->assertTrue($u->active);

        // entra com a senha nova
        $this->post($this->p('/login'), ['email' => 'a@oficina.test', 'password' => 'novaSenha99'])->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_recusa_senha_fraca_ou_repetida_errada_e_email_inexistente(): void
    {
        $u = User::create(['name' => 'Sócio A', 'email' => 'a@oficina.test', 'password' => 'antiga123', 'role' => 'master', 'active' => true]);

        $this->artisan('pista1:nova-senha', ['email' => 'a@oficina.test'])
            ->expectsQuestion('Nova senha para Sócio A (mín. 8, com letras e números)', '123')
            ->expectsQuestion('Repita a nova senha', '123')
            ->assertFailed();
        $this->artisan('pista1:nova-senha', ['email' => 'a@oficina.test'])
            ->expectsQuestion('Nova senha para Sócio A (mín. 8, com letras e números)', 'novaSenha99')
            ->expectsQuestion('Repita a nova senha', 'outraSenha99')
            ->assertFailed();
        $this->assertTrue(Hash::check('antiga123', $u->fresh()->password));

        $this->artisan('pista1:nova-senha', ['email' => 'nao@existe.test'])->assertFailed();
    }
}
