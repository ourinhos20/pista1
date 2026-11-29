<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa "Aguardando pagamento": depois que o cliente aprova, o mecânico só começa
 * com o sinal ou o pagamento lançado. Guarda o link de pagamento (InfinitePay)
 * que o balcão gerou e mandou pelo WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_orders', 'payment_link')) {
            Schema::table('service_orders', function (Blueprint $table) {
                $table->string('payment_link', 500)->nullable()->after('payment_method');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('service_orders', 'payment_link')) {
            Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('payment_link'));
        }
    }
};
