<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agendamento pelo site fica "a confirmar" até o cliente confirmar pelo WhatsApp
 * e o balcão marcar como confirmado (proteção contra trote). Os antigos já contam como confirmados.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_orders', 'confirmed_at')) {
            Schema::table('service_orders', function (Blueprint $table) {
                $table->timestamp('confirmed_at')->nullable()->after('scheduled_at');
            });
            DB::table('service_orders')->whereNull('confirmed_at')->update(['confirmed_at' => DB::raw('created_at')]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('service_orders', 'confirmed_at')) {
            Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('confirmed_at'));
        }
    }
};
