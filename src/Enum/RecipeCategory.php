<?php

declare(strict_types=1);

namespace App\Enum;

/** Catégorie éditoriale d'une recette. */
enum RecipeCategory: string
{
    case STARTER = 'STARTER';
    case MAIN = 'MAIN';
    case DESSERT = 'DESSERT';
    case PASTRY = 'PASTRY';

    public function label(): string
    {
        return match ($this) {
            self::STARTER => 'Entrées',
            self::MAIN => 'Plats',
            self::DESSERT => 'Gâteaux & Desserts',
            self::PASTRY => 'Pâtes & Boulangerie',
        };
    }

    public function singularLabel(): string
    {
        return match ($this) {
            self::STARTER => 'Entrée',
            self::MAIN => 'Plat',
            self::DESSERT => 'Gâteau & Dessert',
            self::PASTRY => 'Pâte & Boulangerie',
        };
    }

    public function slug(): string
    {
        return match ($this) {
            self::STARTER => 'entrees',
            self::MAIN => 'plats',
            self::DESSERT => 'desserts',
            self::PASTRY => 'boulangerie',
        };
    }

    public function fallbackEmoji(): string
    {
        return match ($this) {
            self::STARTER => '🥗',
            self::MAIN => '🍲',
            self::DESSERT => '🍰',
            self::PASTRY => '🥖',
        };
    }

    public static function fromSlugOrValue(string $raw): ?self
    {
        $normalized = mb_strtolower(trim($raw));
        foreach (self::cases() as $case) {
            if ($case->slug() === $normalized || mb_strtolower($case->value) === $normalized) {
                return $case;
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
