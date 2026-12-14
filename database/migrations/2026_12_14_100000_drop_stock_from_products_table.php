<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A products.stock mező kivezetésre kerül: a készletkezelés a
     * product_stocks (raktárankénti) táblában történik, a webshopos
     * rendelhetőséget pedig az in_stock flag határozza meg.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('stock');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->integer('stock')->default(1)->after('description');
        });
    }
};
