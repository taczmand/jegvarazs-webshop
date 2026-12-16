<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('satisfaction_survey_responses', function (Blueprint $table) {
            $table->string('related_type')
                ->nullable()
                ->after('satisfaction_survey_id')
                ->comment('Polimorfikusan kapcsolódó entitás típusa');
            $table->unsignedBigInteger('related_id')
                ->nullable()
                ->after('related_type')
                ->comment('Polimorfikusan kapcsolódó entitás azonosítója');

            $table->index(['related_type', 'related_id'], 'ss_responses_related_index');
        });

        DB::table('satisfaction_survey_responses')
            ->whereNotNull('customer_id')
            ->update([
                'related_type' => Customer::class,
                'related_id' => DB::raw('customer_id'),
            ]);

        Schema::table('satisfaction_survey_responses', function (Blueprint $table) {
            $table->index('satisfaction_survey_id', 'ss_responses_survey_id_index');
            $table->dropForeign(['customer_id']);
        });

        Schema::table('satisfaction_survey_responses', function (Blueprint $table) {
            $table->dropIndex('ss_responses_survey_customer_index');
            $table->dropColumn('customer_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('satisfaction_survey_responses', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')
                ->nullable()
                ->after('satisfaction_survey_id')
                ->comment('Bejelentkezett vásárló, ha volt (customers.id)');
        });

        DB::table('satisfaction_survey_responses')
            ->where('related_type', Customer::class)
            ->update([
                'customer_id' => DB::raw('related_id'),
            ]);

        Schema::table('satisfaction_survey_responses', function (Blueprint $table) {
            $table->dropIndex('ss_responses_related_index');
            $table->dropColumn(['related_type', 'related_id']);

            $table->foreign('customer_id')
                ->references('id')
                ->on('customers')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->index(['satisfaction_survey_id', 'customer_id'], 'ss_responses_survey_customer_index');
            $table->dropIndex('ss_responses_survey_id_index');
        });
    }
};
