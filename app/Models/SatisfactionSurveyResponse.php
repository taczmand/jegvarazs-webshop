<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SatisfactionSurveyResponse extends Model
{
    protected $guarded = [];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(SatisfactionSurvey::class, 'satisfaction_survey_id');
    }

    public function related(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'related_type', 'related_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(SatisfactionSurveyAnswer::class);
    }

    public function relatedTypeLabel(): string
    {
        return match ($this->related_type) {
            Customer::class => 'Vásárló',
            Client::class => 'Ügyfél',
            Worksheet::class => 'Munkalap',
            null, '' => 'Nincs hozzárendelve',
            default => class_basename($this->related_type),
        };
    }

    public function relatedDisplayName(): ?string
    {
        $related = $this->related;

        if (!$related) {
            return null;
        }

        if ($related instanceof Customer) {
            $name = trim(($related->last_name ?? '') . ' ' . ($related->first_name ?? ''));

            return $name !== '' ? $name : 'Vásárló #' . $related->id;
        }

        if ($related instanceof Client) {
            return $related->name ?: 'Ügyfél #' . $related->id;
        }

        if ($related instanceof Worksheet) {
            return '#' . $related->id . ' – ' . $related->work_name;
        }

        if (isset($related->name) && trim((string) $related->name) !== '') {
            return trim((string) $related->name);
        }

        return class_basename($related) . ' #' . $related->getKey();
    }

    public function relatedContactItems(): array
    {
        $related = $this->related;

        if (!$related) {
            return [];
        }

        return array_values(array_filter([
            $related->email ?? null,
            $related->phone ?? null,
        ]));
    }
}
