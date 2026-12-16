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
        Schema::create('satisfaction_survey_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('satisfaction_survey_id')
                ->constrained('satisfaction_surveys')
                ->cascadeOnDelete()
                ->cascadeOnUpdate()
                ->comment('Kapcsolódó kérdőív (satisfaction_surveys.id)');
            $table->string('question_text')->comment('Kérdés szövege');
            $table->string('type')->default('scale')->comment('Kérdés típusa: scale, yesno, text, choice');
            $table->json('options')->nullable()->comment('Válaszlehetőségek (choice típusnál)');
            $table->unsignedInteger('sort_order')->default(0)->comment('Sorrend a kérdőíven belül');
            $table->boolean('required')->default(true)->comment('Kötelező-e megválaszolni');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('satisfaction_survey_questions');
    }
};
