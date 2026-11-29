<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Cria o administrador (suporte) no servidor: o primeiro acesso do sistema.
 * Ele cria os sócios, o balcão e os mecânicos em Sistema › Usuários.
 *
 *   php artisan pista1:criar-admin
 */
class CriarAdmin extends Command
{
    protected $signature = 'pista1:criar-admin {--nome=} {--email=}';

    protected $description = 'Cria o administrador (suporte): usuários, senhas e backup';

    public function handle(): int
    {
        $name = $this->option('nome') ?: $this->ask('Nome do administrador', 'Administrador');
        $email = $this->option('email') ?: $this->ask('E-mail (login)');
        $password = $this->secret('Senha (mín. 8, com letras e números)');
        $confirm = $this->secret('Repita a senha');

        $v = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirm],
            ['name' => ['required', 'max:255'], 'email' => ['required', 'email', 'unique:users,email'], 'password' => ['required', 'confirmed', Password::defaults()]],
        );
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'admin', 'active' => true]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Administrador criado: {$email}. Entre em /".config('oficina.panel_path').'/login e crie os sócios em Sistema › Usuários.');

        return self::SUCCESS;
    }
}
