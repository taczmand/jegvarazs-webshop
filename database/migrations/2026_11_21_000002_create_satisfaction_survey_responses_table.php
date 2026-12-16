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
        Schema::create('satisfaction_survey_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('satisfaction_survey_id')
                ->constrained('satisfaction_surveys')
                ->cascadeOnDelete()
                ->cascadeOnUpdate()
                ->comment('Kitöltött kérdőív (satisfaction_surveys.id)');
            $table->foreignId('customer_id')
                ->nullable()
                ->constrained('customers')
                ->nullOnDelete()
                ->cascadeOnUpdate()
                ->comment('Bejelentkezett vásárló, ha volt (customers.id)');
            $table->timestamp('submitted_at')->nullable()->comment('Kitöltés beküldésének időpontja');
            $table->timestamps();

            $table->index(['satisfaction_survey_id', 'customer_id'], 'ss_responses_survey_customer_index');
        });

        Schema::create('satisfaction_survey_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('satisfaction_survey_response_id')
                ->constrained('satisfaction_survey_responses', 'id', 'ss_answers_response_foreign')
                ->cascadeOnDelete()
                ->cascadeOnUpdate()
                ->comment('Kapcsolódó kitöltés (satisfaction_survey_responses.id)');
            $table->foreignId('satisfaction_survey_question_id')
                ->constrained('satisfaction_survey_questions', 'id', 'ss_answers_question_foreign')
                ->cascadeOnDelete()
                ->cascadeOnUpdate()
                ->comment('Megválaszolt kérdés (satisfaction_survey_questions.id)');
            $table->text('answer_value')->nullable()->comment('Strukturált válaszérték (pl. 1-5, igen/nem, választott opció)');
            $table->text('answer_text')->nullable()->comment('Megjeleníthető vagy szabad szöveges válasz');
            $table->timestamps();

            $table->unique(
                ['satisfaction_survey_response_id', 'satisfaction_survey_question_id'],
                'ss_response_question_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('satisfaction_survey_answers');
        Schema::dropIfExists('satisfaction_survey_responses');
    }
};
