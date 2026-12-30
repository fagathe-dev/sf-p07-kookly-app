<?php

declare(strict_types=1);

namespace App\Enum;

/** Unité de mesure d'une ligne d'ingrédient. */
enum MeasurementUnit: string
{
    case G = 'G';
    case ML = 'ML';
    case PIECE = 'PIECE';
    case TBSP = 'TBSP';
    case TSP = 'TSP';
    case PINCH = 'PINCH';

    public function label(): string
    {
        return match ($this) {
            self::G => 'g',
            self::ML => 'ml',
            self::PIECE => 'pièce(s)',
            self::TBSP => 'c. à soupe',
            self::TSP => 'c. à café',
            self::PINCH => 'pincée(s)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
