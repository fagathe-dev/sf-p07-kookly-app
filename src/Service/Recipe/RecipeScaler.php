<?php

declare(strict_types=1);

namespace App\Service\Recipe;

/**
 * Proportionnalité des quantités (miroir strict de `scaleIngredient` en TypeScript) :
 * arrondi à 0,5 près sous 10 (jamais 0 pour une quantité positive), à l'entier au-delà ;
 * dose de base conservée si non scalable.
 */
final readonly class RecipeScaler
{
    public function scale(float $quantity, int $baseServings, int $targetServings, bool $isScalable): float
    {
        if (!$isScalable || $baseServings <= 0 || $targetServings === $baseServings) {
            return $quantity;
        }

        return self::round($quantity * $targetServings / $baseServings);
    }

    public static function round(float $value): float
    {
        if ($value <= 0) {
            return 0.0;
        }
        if ($value < 10) {
            return max(0.5, round($value * 2) / 2);
        }

        return round($value);
    }
}
