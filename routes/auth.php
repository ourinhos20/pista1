<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Route;

/*
| Apenas entrar e sair. Cadastro público, "esqueci minha senha" e verificação
| de e-mail foram removidos: quem cria usuários e redefine senhas é o administrador
| (tela Usuários). Isso também evita depender de envio de e-mail na hospedagem.
*/
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');
