<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O dono tirou a conferência dos preços pelo sócio: o balcão envia o orçamento
 * (WhatsApp ou impresso) direto. As colunas da conferência saem da OS.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_orders', 'price_checked_by')) {
            return;
        }
        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('price_checked_by');
        });
        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropColumn(['price_review_at', 'price_checked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->timestamp('price_review_at')->nullable()->after('work_done_at');
            $table->timestamp('price_checked_at')->nullable()->after('price_review_at');
            $table->foreignId('price_checked_by')->nullable()->after('price_checked_at')->constrained('users')->nullOnDelete();
        });
    }
};
