<?php

namespace App\Enums;

enum SatisfactionSurveyTrigger: string
{
    case WorksheetCompleted = 'worksheet_completed';

    public function label(): string
    {
        return match ($this) {
            self::WorksheetCompleted => 'Munkalap kész állapotra kerül',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
