<?php

declare(strict_types=1);

namespace App\Enum;

/** Statut d'une recette dans le carnet personnel. */
enum UserRecipeStatus: string
{
    case BOOKMARKED = 'BOOKMARKED';
    case COOKED = 'COOKED';

    public function label(): string
    {
        return match ($this) {
            self::BOOKMARKED => 'À tester',
            self::COOKED => 'Déjà fait',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
