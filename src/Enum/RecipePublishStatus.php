<?php

declare(strict_types=1);

namespace App\Enum;

/** Statut éditorial d'une recette : la zone publique et l'espace membre ne voient que PUBLISHED. */
enum RecipePublishStatus: string
{
    case DRAFT = 'DRAFT';
    case PUBLISHED = 'PUBLISHED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Brouillon',
            self::PUBLISHED => 'Publiée',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
