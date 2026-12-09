<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "diagnostico" tem 11 letras e o campo booking_kind foi criado com 10: no MySQL o agendamento
 * de diagnóstico dava erro 500 (o SQLite dos testes não confere o tamanho). Aumenta para 20.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE service_orders MODIFY booking_kind VARCHAR(20) NULL');
        }
    }

    public function down(): void
    {
        // não volta para 10: cortaria os agendamentos de diagnóstico já gravados
    }
};
