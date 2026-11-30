<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_offers', function (Blueprint $table) {
            $table->string('recipient_name', 255)->nullable()->after('recipient_email');
            $table->string('recipient_address', 500)->nullable()->after('recipient_name');
            $table->string('recipient_tax_number', 255)->nullable()->after('recipient_address');
            $table->string('recipient_phone', 50)->nullable()->after('recipient_tax_number');
        });
    }

    public function down(): void
    {
        Schema::table('partner_offers', function (Blueprint $table) {
            $table->dropColumn([
                'recipient_name',
                'recipient_address',
                'recipient_tax_number',
                'recipient_phone',
            ]);
        });
    }
};
