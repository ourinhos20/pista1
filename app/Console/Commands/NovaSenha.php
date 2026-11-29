<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Emergência: troca a senha de um usuário pelo terminal do servidor (cPanel).
 * Para quando ninguém consegue entrar (nem o administrador). Só quem acessa a hospedagem consegue usar.
 *
 *   php artisan pista1:nova-senha socio@email.com
 */
class NovaSenha extends Command
{
    protected $signature = 'pista1:nova-senha {email : e-mail (login) do usuário}';

    protected $description = 'Troca a senha de um usuário (emergência, quando ninguém consegue entrar)';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('Não existe usuário com esse e-mail. Usuários cadastrados:');
            User::orderBy('name')->get(['name', 'email', 'role'])->each(fn ($u) => $this->line("  {$u->email}  ({$u->name}, {$u->role})"));

            return self::FAILURE;
        }

        $password = $this->secret("Nova senha para {$user->name} (mín. 8, com letras e números)");
        $confirm = $this->secret('Repita a nova senha');

        $v = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirm],
            ['password' => ['required', 'confirmed', Password::defaults()]],
        );
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        // senha nova derruba as sessões abertas com a senha antiga; o acesso volta a ficar ativo
        $user->forceFill(['password' => $password, 'active' => true, 'remember_token' => Str::random(60)])->save();

        $this->info("Senha de {$user->name} trocada. Entre em /".config('oficina.panel_path').'/login e, se quiser, troque em Minha conta.');

        return self::SUCCESS;
    }
}
