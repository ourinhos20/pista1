<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Volta do carro para o serviço: o cliente veio para o orçamento ou o diagnóstico, aprovou e levou o carro.
 * O balcão marca o dia em que ele volta e deixa o carro; esse dia ocupa uma vaga de serviço na agenda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_orders', 'return_at')) {
            Schema::table('service_orders', function (Blueprint $table) {
                $table->timestamp('return_at')->nullable()->after('confirmed_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('service_orders', 'return_at')) {
            Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('return_at'));
        }
    }
};
