<?php

declare(strict_types=1);

namespace App\Enum;

/** Objectif nutritionnel de l'utilisateur. */
enum NutritionalGoal: string
{
    case BALANCE = 'BALANCE';
    case WEIGHT_LOSS = 'WEIGHT_LOSS';
    case MUSCLE_GAIN = 'MUSCLE_GAIN';

    public function label(): string
    {
        return match ($this) {
            self::BALANCE => 'Équilibre',
            self::WEIGHT_LOSS => 'Perte de poids',
            self::MUSCLE_GAIN => 'Prise de muscle',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
