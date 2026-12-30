<?php

declare(strict_types=1);

namespace App\Presenter;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\UserRecipe;
use App\Entity\UserTag;
use App\Enum\DietTag;
use App\Enum\IngredientFlag;
use App\Media\PublicUrlGenerator;
use App\Service\Recipe\RecipeDietResolver;

/**
 * Sérialisation JSON des ingrédients et recettes.
 * Les régimes exposés sur une recette ne contiennent JAMAIS HALAL ni KOSHER (publicBadgesForRecipe).
 */
final readonly class CatalogPresenter
{
    public function __construct(
        private RecipeDietResolver $diets,
        private PublicUrlGenerator $urls,
    ) {
    }

    /** @return array<string, mixed> */
    public function ingredient(Ingredient $ingredient, ?int $usageCount = null, bool $withIcon = false): array
    {
        $data = [
            'id' => $ingredient->getId()->toRfc4122(),
            'name' => $ingredient->getName(),
            'slug' => $ingredient->getSlug(),
            'aisle' => $ingredient->getAisle()->value,
            'isPantryStaple' => $ingredient->isPantryStaple(),
            'compatibleDiets' => self::dietValues($ingredient->getCompatibleDiets()),
            'dietaryFlags' => array_map(static fn (IngredientFlag $f): string => $f->value, $ingredient->getDietaryFlags()),
        ];
        if (null !== $usageCount) {
            $data['usageCount'] = $usageCount;
        }
        if ($withIcon) {
            $data['icon'] = $ingredient->getIcon();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function line(RecipeIngredient $line): array
    {
        $ingredient = $line->getIngredient();

        return [
            'id' => $line->getId()->toRfc4122(),
            'ingredientId' => $ingredient->getId()->toRfc4122(),
            'name' => $ingredient->getName(),
            'slug' => $ingredient->getSlug(),
            'aisle' => $ingredient->getAisle()->value,
            'isPantryStaple' => $ingredient->isPantryStaple(),
            'quantity' => $line->getQuantity(),
            'unit' => $line->getUnit()->value,
            'isScalable' => $line->isScalable(),
            'alternatives' => $line->getAlternatives(),
        ];
    }

    /** @return array<string, mixed> */
    public function summary(Recipe $recipe, ?UserRecipe $entry = null): array
    {
        return [
            'id' => $recipe->getId()->toRfc4122(),
            'slug' => $recipe->getSlug(),
            'title' => $recipe->getTitle(),
            'description' => $recipe->getDescription(),
            'status' => $recipe->getStatus()->value,
            'category' => $recipe->getCategory()->value,
            'difficulty' => $recipe->getDifficulty(),
            'prepTimeMinutes' => $recipe->getPrepTimeMinutes(),
            'cookTimeMinutes' => $recipe->getCookTimeMinutes(),
            'baseServings' => $recipe->getBaseServings(),
            'kcalPerServing' => $recipe->getKcalPerServing(),
            'isWeightLoss' => $recipe->isWeightLoss(),
            'imageUrl' => $recipe->getImage($this->urls->domain()),
            'diets' => self::dietValues($this->diets->publicBadgesForRecipe($recipe)),
            'ingredients' => array_map($this->line(...), $recipe->getIngredients()->toArray()),
            'notebook' => null === $entry ? null : $this->notebookEntry($entry),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Recipe $recipe, ?UserRecipe $entry = null): array
    {
        return [
            ...$this->summary($recipe, $entry),
            'steps' => $recipe->getSteps(),
            'createdAt' => $recipe->getCreatedAt()->format(\DATE_ATOM),
            'updatedAt' => $recipe->getUpdatedAt()->format(\DATE_ATOM),
        ];
    }

    /**
     * @param list<Recipe>               $recipes
     * @param array<string, UserRecipe> $notebook
     *
     * @return list<array<string, mixed>>
     */
    public function summaries(array $recipes, array $notebook = []): array
    {
        return array_map(
            fn (Recipe $recipe): array => $this->summary($recipe, $notebook[$recipe->getId()->toRfc4122()] ?? null),
            $recipes,
        );
    }

    /** @return array<string, mixed> */
    public function notebookEntry(UserRecipe $entry): array
    {
        return [
            'status' => $entry->getStatus()->value,
            'rating' => $entry->getRating(),
            'personalNote' => $entry->getPersonalNote(),
            'cookedCount' => $entry->getCookedCount(),
            'lastCookedAt' => $entry->getLastCookedAt()?->format(\DATE_ATOM),
            'tagIds' => array_values(array_map(
                static fn (UserTag $tag): string => $tag->getId()->toRfc4122(),
                $entry->getTags()->toArray(),
            )),
        ];
    }

    /**
     * @param list<DietTag> $diets
     *
     * @return list<string>
     */
    private static function dietValues(array $diets): array
    {
        return array_map(static fn (DietTag $diet): string => $diet->value, $diets);
    }
}
