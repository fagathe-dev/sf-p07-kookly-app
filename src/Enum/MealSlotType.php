<?php

declare(strict_types=1);

namespace App\Enum;

/** Type de créneau du planning hebdomadaire. */
enum MealSlotType: string
{
    case LUNCH = 'LUNCH';
    case DINNER = 'DINNER';
    case BAKING = 'BAKING';

    public function label(): string
    {
        return match ($this) {
            self::LUNCH => 'Déjeuner',
            self::DINNER => 'Dîner',
            self::BAKING => 'Gâteaux de la semaine',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
