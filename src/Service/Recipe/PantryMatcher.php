<?php

declare(strict_types=1);

namespace App\Service\Recipe;

use App\Entity\Recipe;

/**
 * Matching « Frigo & Placards » (miroir PHP de `assets/ts/domain/pantry-matcher.ts`) :
 * - les produits de placard (isPantryStaple) sont ignorés ;
 * - les doublons d'ingrédient sont dédupliqués ;
 * - tri par ratio décroissant, puis nombre de manquants croissant, puis titre.
 *
 * @phpstan-type MissingIngredient array{ingredientId: string, slug: string, name: string}
 * @phpstan-type MatchResult array{recipeId: string, total: int, available: int, ratio: float, isReady: bool, label: string, missing: list<MissingIngredient>}
 */
final readonly class PantryMatcher
{
    /**
     * @param list<string> $pantryIds
     *
     * @return MatchResult
     */
    public function match(Recipe $recipe, array $pantryIds): array
    {
        $pantry = array_flip($pantryIds);
        $seen = [];
        $counted = [];

        foreach ($recipe->getIngredients() as $line) {
            $ingredient = $line->getIngredient();
            $id = $ingredient->getId()->toRfc4122();
            if ($ingredient->isPantryStaple() || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $counted[] = [
                'ingredientId' => $id,
                'slug' => $ingredient->getSlug(),
                'name' => $ingredient->getName(),
            ];
        }

        $missing = array_values(array_filter(
            $counted,
            static fn (array $item): bool => !isset($pantry[$item['ingredientId']]),
        ));
        $total = \count($counted);
        $available = $total - \count($missing);
        $ratio = 0 === $total ? 1.0 : $available / $total;
        $isReady = [] === $missing;

        return [
            'recipeId' => $recipe->getId()->toRfc4122(),
            'total' => $total,
            'available' => $available,
            'ratio' => $ratio,
            'isReady' => $isReady,
            'label' => $isReady ? '100 % prêt' : \sprintf('%d/%d ingrédients', $available, $total),
            'missing' => $missing,
        ];
    }

    /**
     * @param list<Recipe> $recipes
     * @param list<string> $pantryIds
     *
     * @return list<array{recipe: Recipe, match: MatchResult}>
     */
    public function sortByMatch(array $recipes, array $pantryIds): array
    {
        $scored = array_map(
            fn (Recipe $recipe): array => ['recipe' => $recipe, 'match' => $this->match($recipe, $pantryIds)],
            $recipes,
        );

        usort($scored, static function (array $a, array $b): int {
            $byRatio = $b['match']['ratio'] <=> $a['match']['ratio'];
            if (0 !== $byRatio) {
                return $byRatio;
            }
            $byMissing = \count($a['match']['missing']) <=> \count($b['match']['missing']);
            if (0 !== $byMissing) {
                return $byMissing;
            }

            return strcasecmp($a['recipe']->getTitle(), $b['recipe']->getTitle());
        });

        return $scored;
    }
}
