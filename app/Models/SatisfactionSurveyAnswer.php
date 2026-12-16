<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SatisfactionSurveyAnswer extends Model
{
    protected $guarded = [];

    public function response(): BelongsTo
    {
        return $this->belongsTo(SatisfactionSurveyResponse::class, 'satisfaction_survey_response_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(SatisfactionSurveyQuestion::class, 'satisfaction_survey_question_id');
    }
}
