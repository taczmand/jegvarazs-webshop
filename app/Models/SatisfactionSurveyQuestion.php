<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SatisfactionSurveyQuestion extends Model
{
    public const TYPES = [
        'scale' => 'Skála (1-5)',
        'yesno' => 'Igen / Nem',
        'text' => 'Szabad szöveg',
        'choice' => 'Választós (egy válasz)',
    ];

    protected $guarded = [];

    protected $casts = [
        'options' => 'array',
        'required' => 'boolean',
    ];

    public function survey()
    {
        return $this->belongsTo(SatisfactionSurvey::class, 'satisfaction_survey_id');
    }

    public function answers()
    {
        return $this->hasMany(SatisfactionSurveyAnswer::class, 'satisfaction_survey_question_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
