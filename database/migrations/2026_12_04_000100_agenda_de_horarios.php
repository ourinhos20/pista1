<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda de horários: cada agendamento é "orçamento" (rápido) ou "serviço" (o carro fica),
 * dias fechados (feriado, folga, sem vaga de serviço) e as regras da agenda que o sócio ajusta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_orders', 'booking_kind')) {
            Schema::table('service_orders', function (Blueprint $table) {
                $table->string('booking_kind', 10)->nullable()->after('service_type'); // orcamento | servico
            });
        }

        if (! Schema::hasTable('agenda_blocks')) {
            Schema::create('agenda_blocks', function (Blueprint $table) {
                $table->id();
                $table->date('date')->unique();
                $table->string('scope', 10); // tudo | servico | orcamento
                $table->string('reason', 120)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->string('key', 60)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('agenda_blocks');
        if (Schema::hasColumn('service_orders', 'booking_kind')) {
            Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('booking_kind'));
        }
    }
};
