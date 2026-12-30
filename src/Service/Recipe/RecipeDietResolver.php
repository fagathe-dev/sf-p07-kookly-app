<?php

declare(strict_types=1);

namespace App\Service\Recipe;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Enum\DietTag;
use App\Enum\IngredientFlag;

/**
 * Déduit dynamiquement tous les régimes et filtres compatibles d'une recette :
 * - badges publics (VEGAN, GLUTEN_FREE, LACTOSE_FREE, LEGUME_FREE, MUSHROOM_FREE) :
 *   intersection des `compatibleDiets` de tous les ingrédients ;
 * - filtres invisibles (HALAL, KOSHER, isPublicBadge() === false) :
 *   - HALAL : exclu si au moins un ingrédient porte PORK ou ALCOHOL ;
 *   - KOSHER : exclu si au moins un ingrédient porte PORK ou SHELLFISH,
 *     ou si la recette combine au moins un ingrédient MEAT et un ingrédient DAIRY.
 * Une recette sans ingrédient n'est compatible avec aucun régime.
 */
final readonly class RecipeDietResolver
{
    /**
     * Tous les régimes compatibles (badges publics + filtres invisibles HALAL / KOSHER).
     *
     * @return list<DietTag>
     */
    public function forRecipe(Recipe $recipe): array
    {
        $ingredients = [];
        foreach ($recipe->getIngredients() as $line) {
            $ingredients[] = $line->getIngredient();
        }

        return $this->forIngredients($ingredients);
    }

    /**
     * Uniquement les badges publics (jamais HALAL ni KOSHER) : à utiliser dans toute vue / JSON-LD.
     *
     * @return list<DietTag>
     */
    public function publicBadgesForRecipe(Recipe $recipe): array
    {
        return array_values(array_filter(
            $this->forRecipe($recipe),
            static fn (DietTag $diet): bool => $diet->isPublicBadge(),
        ));
    }

    /**
     * @param list<Ingredient> $ingredients
     *
     * @return list<DietTag>
     */
    public function forIngredients(array $ingredients): array
    {
        if ([] === $ingredients) {
            return [];
        }

        $publicDiets = DietTag::publicValues();
        $hasPork = false;
        $hasAlcohol = false;
        $hasShellfish = false;
        $hasMeat = false;
        $hasDairy = false;

        foreach ($ingredients as $ingredient) {
            $compatible = array_map(static fn (DietTag $d): string => $d->value, $ingredient->getCompatibleDiets());
            $publicDiets = array_intersect($publicDiets, $compatible);

            $hasPork = $hasPork || $ingredient->hasFlag(IngredientFlag::PORK);
            $hasAlcohol = $hasAlcohol || $ingredient->hasFlag(IngredientFlag::ALCOHOL);
            $hasShellfish = $hasShellfish || $ingredient->hasFlag(IngredientFlag::SHELLFISH);
            $hasMeat = $hasMeat || $ingredient->hasFlag(IngredientFlag::MEAT);
            $hasDairy = $hasDairy || $ingredient->hasFlag(IngredientFlag::DAIRY);
        }

        $resolved = $publicDiets;
        if (!$hasPork && !$hasAlcohol) {
            $resolved[] = DietTag::HALAL->value;
        }
        if (!$hasPork && !$hasShellfish && !($hasMeat && $hasDairy)) {
            $resolved[] = DietTag::KOSHER->value;
        }

        return array_values(array_filter(
            DietTag::cases(),
            static fn (DietTag $diet): bool => \in_array($diet->value, $resolved, true),
        ));
    }

    /**
     * @param list<DietTag> $required
     */
    public function isCompatible(Recipe $recipe, array $required): bool
    {
        if ([] === $required) {
            return true;
        }

        $diets = $this->forRecipe($recipe);
        foreach ($required as $diet) {
            if (!\in_array($diet, $diets, true)) {
                return false;
            }
        }

        return true;
    }
}
