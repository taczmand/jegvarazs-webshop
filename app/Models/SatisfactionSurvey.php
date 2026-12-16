<?php

namespace App\Models;

use App\Enums\SatisfactionSurveyTrigger;
use Illuminate\Database\Eloquent\Model;

class SatisfactionSurvey extends Model
{
    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
        'trigger' => SatisfactionSurveyTrigger::class,
    ];

    public function questions()
    {
        return $this->hasMany(SatisfactionSurveyQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    public function responses()
    {
        return $this->hasMany(SatisfactionSurveyResponse::class);
    }
}
