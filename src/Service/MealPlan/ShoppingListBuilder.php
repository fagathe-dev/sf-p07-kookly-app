<?php

declare(strict_types=1);

namespace App\Service\MealPlan;

use App\Entity\MealPlanSlot;
use App\Enum\IngredientAisle;
use App\Service\Recipe\RecipeScaler;

/**
 * Liste de courses (miroir strict de `buildShoppingList` en TypeScript) :
 * - ignore les créneaux de restes (isLeftover) ;
 * - met chaque ligne à l'échelle des parts du créneau, puis somme par couple (ingrédient, unité) ;
 * - sépare les articles déjà en stock (frigo utilisateur ou produits de placard isPantryStaple) ;
 * - regroupe le reste par rayon, dans l'ordre de l'enum IngredientAisle.
 *
 * @phpstan-type ShoppingItem array{ingredientId: string, slug: string, name: string, aisle: string, unit: string, quantity: float, isPantryStaple: bool, recipeIds: list<string>}
 */
final readonly class ShoppingListBuilder
{
    public function __construct(private RecipeScaler $scaler)
    {
    }

    /**
     * @param list<MealPlanSlot> $slots
     * @param list<string>       $pantryIds
     *
     * @return array{aisles: list<array{aisle: string, items: list<ShoppingItem>}>, inStock: list<ShoppingItem>, totalItems: int}
     */
    public function build(array $slots, array $pantryIds): array
    {
        $pantry = array_flip($pantryIds);
        /** @var array<string, ShoppingItem> $items */
        $items = [];

        foreach ($slots as $slot) {
            if ($slot->isLeftover()) {
                continue;
            }
            $recipe = $slot->getRecipe();
            foreach ($recipe->getIngredients() as $line) {
                $ingredient = $line->getIngredient();
                $id = $ingredient->getId()->toRfc4122();
                $key = $id.'|'.$line->getUnit()->value;
                $quantity = $this->scaler->scale(
                    $line->getQuantity(),
                    $recipe->getBaseServings(),
                    $slot->getServings(),
                    $line->isScalable(),
                );

                if (!isset($items[$key])) {
                    $items[$key] = [
                        'ingredientId' => $id,
                        'slug' => $ingredient->getSlug(),
                        'name' => $ingredient->getName(),
                        'aisle' => $ingredient->getAisle()->value,
                        'unit' => $line->getUnit()->value,
                        'quantity' => 0.0,
                        'isPantryStaple' => $ingredient->isPantryStaple(),
                        'recipeIds' => [],
                    ];
                }
                $items[$key]['quantity'] += $quantity;
                $recipeId = $recipe->getId()->toRfc4122();
                if (!\in_array($recipeId, $items[$key]['recipeIds'], true)) {
                    $items[$key]['recipeIds'][] = $recipeId;
                }
            }
        }

        $inStock = [];
        $byAisle = [];
        foreach ($items as $item) {
            $item['quantity'] = RecipeScaler::round($item['quantity']);
            if (isset($pantry[$item['ingredientId']]) || $item['isPantryStaple']) {
                $inStock[] = $item;
            } else {
                $byAisle[$item['aisle']][] = $item;
            }
        }

        $sortByName = static fn (array $a, array $b): int => strcmp($a['name'], $b['name']);
        $aisles = [];
        foreach (IngredientAisle::cases() as $aisle) {
            if (!isset($byAisle[$aisle->value])) {
                continue;
            }
            usort($byAisle[$aisle->value], $sortByName);
            $aisles[] = ['aisle' => $aisle->value, 'items' => $byAisle[$aisle->value]];
        }
        usort($inStock, $sortByName);

        return [
            'aisles' => $aisles,
            'inStock' => $inStock,
            'totalItems' => array_sum(array_map(static fn (array $group): int => \count($group['items']), $aisles)),
        ];
    }
}
