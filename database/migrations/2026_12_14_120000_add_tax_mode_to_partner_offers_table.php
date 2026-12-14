<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adózási mód a partner árajánlatokhoz:
     * 'vatable' = áfás (alapértelmezett), 'aam' = alanyi adómentes.
     */
    public function up(): void
    {
        Schema::table('partner_offers', function (Blueprint $table) {
            $table->string('tax_mode', 20)->default('vatable')->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('partner_offers', function (Blueprint $table) {
            $table->dropColumn('tax_mode');
        });
    }
};
