<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conferência dos preços pelo sócio: o balcão lança os valores e pede a conferência;
 * o sócio olha (e ajusta, se precisar) e confirma. Só então o orçamento vai ao cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->timestamp('price_review_at')->nullable()->after('work_done_at');
            $table->timestamp('price_checked_at')->nullable()->after('price_review_at');
            $table->foreignId('price_checked_by')->nullable()->after('price_checked_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('price_checked_by');
            $table->dropColumn(['price_review_at', 'price_checked_at']);
        });
    }
};
