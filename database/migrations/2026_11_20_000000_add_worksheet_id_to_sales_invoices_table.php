<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->foreignId('worksheet_id')
                ->nullable()
                ->after('related_contract_id')
                ->constrained('worksheets')
                ->nullOnDelete()
                ->cascadeOnUpdate()
                ->comment('Kapcsolódó munkalap azonosító (worksheets.id)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropForeign(['worksheet_id']);
            $table->dropColumn('worksheet_id');
        });
    }
};
