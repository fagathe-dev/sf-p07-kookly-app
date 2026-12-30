<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Enum\DietTag;
use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use App\Repository\IngredientRepository;
use App\Repository\RecipeIngredientRepository;
use App\Repository\RecipeRepository;
use App\Service\Recipe\RecipeDietResolver;

/** Synthèse du catalogue pour le dashboard du back-office. */
final readonly class CatalogStats
{
    public function __construct(
        private RecipeRepository $recipes,
        private IngredientRepository $ingredients,
        private RecipeIngredientRepository $lines,
        private RecipeDietResolver $diets,
    ) {
    }

    /** @return array<string, mixed> */
    public function compute(): array
    {
        $byStatus = $this->recipes->countByStatus();
        $byCategory = $this->recipes->countByCategory();

        // Couverture des badges publics uniquement
        $coverage = array_fill_keys(DietTag::publicValues(), 0);
        $published = $this->recipes->findPublishedWithIngredients();
        foreach ($published as $recipe) {
            foreach ($this->diets->publicBadgesForRecipe($recipe) as $diet) {
                ++$coverage[$diet->value];
            }
        }

        $categories = [];
        foreach (RecipeCategory::cases() as $category) {
            $categories[$category->value] = $byCategory[$category->value] ?? 0;
        }

        return [
            'recipes' => [
                'total' => array_sum($byStatus),
                'published' => $byStatus[RecipePublishStatus::PUBLISHED->value] ?? 0,
                'draft' => $byStatus[RecipePublishStatus::DRAFT->value] ?? 0,
            ],
            'byCategory' => $categories,
            'dietCoverage' => $coverage,
            'publishedCount' => \count($published),
            'ingredientCount' => $this->ingredients->count([]),
            'topIngredients' => $this->lines->topIngredients(10),
        ];
    }
}
