<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Régime ou filtre alimentaire :
 * - badges publics (isPublicBadge() === true) : affichés sur les cartes et fiches recettes ;
 * - filtres invisibles (HALAL, KOSHER → isPublicBadge() === false) : uniquement dans l'onboarding
 *   et les préférences/filtres membre, jamais affichés en badge sur une recette.
 */
enum DietTag: string
{
    case VEGAN = 'VEGAN';
    case GLUTEN_FREE = 'GLUTEN_FREE';
    case LACTOSE_FREE = 'LACTOSE_FREE';
    case LEGUME_FREE = 'LEGUME_FREE';
    case MUSHROOM_FREE = 'MUSHROOM_FREE';
    case HALAL = 'HALAL';
    case KOSHER = 'KOSHER';

    public function isPublicBadge(): bool
    {
        return match ($this) {
            self::HALAL, self::KOSHER => false,
            default => true,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::VEGAN => 'Vegan',
            self::GLUTEN_FREE => 'Sans gluten',
            self::LACTOSE_FREE => 'Sans lactose',
            self::LEGUME_FREE => 'Sans légumineuses',
            self::MUSHROOM_FREE => 'Sans champignons',
            self::HALAL => 'Halal',
            self::KOSHER => 'Casher',
        };
    }

    public function publicSlug(): ?string
    {
        return match ($this) {
            self::VEGAN => 'vegan',
            self::GLUTEN_FREE => 'sans-gluten',
            self::LACTOSE_FREE => 'sans-lactose',
            self::LEGUME_FREE => 'sans-legumineuses',
            self::MUSHROOM_FREE => 'sans-champignons',
            self::HALAL, self::KOSHER => null,
        };
    }

    public static function fromPublicSlug(string $slug): ?self
    {
        $normalized = mb_strtolower(trim($slug));
        foreach (self::publicCases() as $case) {
            if ($case->publicSlug() === $normalized) {
                return $case;
            }
        }

        return null;
    }

    /** @return list<self> */
    public static function publicCases(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $case): bool => $case->isPublicBadge(),
        ));
    }

    /** @return list<self> */
    public static function invisibleCases(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $case): bool => !$case->isPublicBadge(),
        ));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /** @return list<string> */
    public static function publicValues(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::publicCases());
    }
}
