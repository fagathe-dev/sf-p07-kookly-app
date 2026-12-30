<?php

declare(strict_types=1);

namespace App\Enum;

/** Rayon du magasin, utilisé pour regrouper la liste de courses. */
enum IngredientAisle: string
{
    case PRODUCE = 'PRODUCE';
    case GROCERY = 'GROCERY';
    case FRESH = 'FRESH';
    case PROTEIN = 'PROTEIN';
    case PANTRY = 'PANTRY';

    public function label(): string
    {
        return match ($this) {
            self::PRODUCE => 'Fruits & légumes',
            self::GROCERY => 'Épicerie',
            self::FRESH => 'Frais',
            self::PROTEIN => 'Protéines',
            self::PANTRY => 'Placard',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
