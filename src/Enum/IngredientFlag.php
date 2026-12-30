<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Indicateurs d'exclusion alimentaire portés par un ingrédient, utilisés par
 * RecipeDietResolver pour déduire les filtres invisibles HALAL et KOSHER.
 */
enum IngredientFlag: string
{
    case PORK = 'PORK';
    case ALCOHOL = 'ALCOHOL';
    case SHELLFISH = 'SHELLFISH';
    case MEAT = 'MEAT';
    case DAIRY = 'DAIRY';

    public function label(): string
    {
        return match ($this) {
            self::PORK => 'Porc',
            self::ALCOHOL => 'Alcool',
            self::SHELLFISH => 'Crustacés & mollusques',
            self::MEAT => 'Viande',
            self::DAIRY => 'Produit laitier',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
