<?php

declare(strict_types=1);

namespace App\Service\Recipe;

use App\Entity\Recipe;
use App\Entity\User;
use App\Entity\UserRecipe;
use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\IngredientFlag;
use App\Enum\RecipeCategory;
use App\Enum\UserRecipeStatus;
use App\Repository\RecipeRepository;
use App\Repository\UserRecipeRepository;
use App\Service\Search\SearchNormalizer;

/**
 * Catalogue publié :
 * - zone publique SEO : filtres de régimes publics, pré-filtre dédié « Sans porc (halal) »
 *   (sans jamais afficher de badge Halal/Casher sur les cartes), sélections « Faciles & rapides »
 *   et « Pas cher & anti-gaspi / Mode Dans mon placard » ;
 * - espace membre : User.excludedIngredientIds est TOUJOURS appliqué côté serveur, y compris en Mode Invités,
 *   et les filtres invisibles HALAL / KOSHER sont pris en charge ;
 * - recherche textuelle : insensible aux accents, ligatures (œ/æ) et variations de ponctuation.
 */
final readonly class RecipeCatalog
{
    public function __construct(
        private RecipeRepository $recipes,
        private UserRecipeRepository $notebook,
        private RecipeDietResolver $diets,
    ) {
    }

    /**
     * Recherche publique (zone indexée SEO) : sur le catalogue général /recettes, les paramètres
     * ?diets[]=HALAL ou ?diets[]=KOSHER sont ignorés sauf lorsque $allowHalalPreFilter vaut true
     * (page dédiée pré-filtrée « Recettes sans porc (halal) »).
     *
     * @param list<DietTag> $publicDiets
     * @param list<string>  $ingredientSlugs
     *
     * @return list<Recipe>
     */
    public function searchPublic(
        array $publicDiets = [],
        ?RecipeCategory $category = null,
        ?bool $weightLoss = null,
        ?string $query = null,
        array $ingredientSlugs = [],
        bool $onlyEasy = false,
        bool $onlyBudget = false,
        bool $allowHalalPreFilter = false,
    ): array {
        $allowedDiets = array_values(array_filter(
            $publicDiets,
            static fn (DietTag $diet): bool => $diet->isPublicBadge() || ($allowHalalPreFilter && DietTag::HALAL === $diet),
        ));
        $queryTokens = SearchNormalizer::tokenize($query);
        $requiredSlugs = array_values(array_unique(array_filter(
            array_map(static fn (string $s): string => mb_strtolower(trim($s)), $ingredientSlugs),
            static fn (string $s): bool => '' !== $s,
        )));

        return array_values(array_filter(
            $this->recipes->findPublishedWithIngredients($category, $weightLoss),
            fn (Recipe $recipe): bool => $this->diets->isCompatible($recipe, $allowedDiets)
                && (!$onlyEasy || $this->isEasyAndQuick($recipe))
                && (!$onlyBudget || $this->isBudgetAntiWaste($recipe))
                && $this->matchesQueryTokens($recipe, $queryTokens)
                && $this->containsAllIngredientSlugs($recipe, $requiredSlugs),
        ));
    }

    /**
     * @param list<DietTag> $diets
     *
     * @return array{recipes: list<Recipe>, notebook: array<string, UserRecipe>}
     */
    public function search(
        User $user,
        array $diets = [],
        ?RecipeCategory $category = null,
        ?bool $weightLoss = null,
        ?UserRecipeStatus $status = null,
        ?string $tagId = null,
        ?string $query = null,
    ): array {
        $notebook = $this->notebook->findForUserIndexedByRecipe($user);

        $onlyIds = null;
        if (null !== $status || null !== $tagId) {
            $onlyIds = array_keys(array_filter(
                $notebook,
                static fn (UserRecipe $entry): bool => (null === $status || $entry->getStatus() === $status)
                    && (null === $tagId || $entry->hasTag($tagId)),
            ));
        }

        $queryTokens = SearchNormalizer::tokenize($query);
        $recipes = array_values(array_filter(
            $this->recipes->findPublishedWithIngredients($category, $weightLoss, $onlyIds),
            fn (Recipe $recipe): bool => $this->isVisibleTo($recipe, $user)
                && $this->diets->isCompatible($recipe, $diets)
                && $this->matchesQueryTokens($recipe, $queryTokens),
        ));

        return ['recipes' => $recipes, 'notebook' => $notebook];
    }

    /**
     * Recette facile et rapide du quotidien : difficulté <= 2 et durée totale <= 35 min.
     */
    public function isEasyAndQuick(Recipe $recipe): bool
    {
        return $recipe->getDifficulty() <= 2 && $recipe->getTotalTimeMinutes() <= 35;
    }

    /**
     * Recette économique & anti-gaspi : liste courte (<= 7 ingrédients), difficulté accessible (<= 2),
     * sans crustacés coûteux et composée majoritairement d'ingrédients courants (placard, épicerie, fruits & légumes).
     */
    public function isBudgetAntiWaste(Recipe $recipe): bool
    {
        $lines = $recipe->getIngredients();
        $total = $lines->count();
        if (0 === $total || $total > 7 || $recipe->getDifficulty() > 2) {
            return false;
        }

        $everydayCount = 0;
        foreach ($lines as $line) {
            $ing = $line->getIngredient();
            if ($ing->hasFlag(IngredientFlag::SHELLFISH)) {
                return false;
            }
            if (
                $ing->isPantryStaple()
                || \in_array($ing->getAisle(), [IngredientAisle::PANTRY, IngredientAisle::GROCERY, IngredientAisle::PRODUCE], true)
            ) {
                ++$everydayCount;
            }
        }

        return ($everydayCount / $total) >= 0.5;
    }

    /**
     * @param list<DietTag> $diets
     *
     * @return array{recipe: Recipe, notebook: array<string, UserRecipe>}|null
     */
    public function shuffle(
        User $user,
        array $diets,
        bool $cookedOnly,
        ?RecipeCategory $category = null,
        ?string $excludeId = null,
    ): ?array {
        $result = $this->search($user, $diets, $category, null, $cookedOnly ? UserRecipeStatus::COOKED : null);
        $candidates = $result['recipes'];

        if (null !== $excludeId && \count($candidates) > 1) {
            $candidates = array_values(array_filter(
                $candidates,
                static fn (Recipe $recipe): bool => $recipe->getId()->toRfc4122() !== $excludeId,
            ));
        }

        if ([] === $candidates) {
            return null;
        }

        return [
            'recipe' => $candidates[random_int(0, \count($candidates) - 1)],
            'notebook' => $result['notebook'],
        ];
    }

    public function isVisibleTo(Recipe $recipe, ?User $user = null): bool
    {
        if (!$recipe->isPublished()) {
            return false;
        }

        if (null === $user) {
            return true;
        }

        $excluded = $user->getExcludedIngredientIds();
        if ([] === $excluded) {
            return true;
        }

        foreach ($recipe->getIngredients() as $line) {
            if (\in_array($line->getIngredient()->getId()->toRfc4122(), $excluded, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $queryTokens
     */
    private function matchesQueryTokens(Recipe $recipe, array $queryTokens): bool
    {
        if ([] === $queryTokens) {
            return true;
        }

        $parts = [
            $recipe->getTitle(),
            $recipe->getDescription(),
            $recipe->getCategory()->label(),
        ];
        foreach ($recipe->getIngredients() as $line) {
            $parts[] = $line->getIngredient()->getName();
        }

        return SearchNormalizer::matchesTokens(implode(' ', $parts), $queryTokens);
    }

    /**
     * @param list<string> $requiredSlugs
     */
    private function containsAllIngredientSlugs(Recipe $recipe, array $requiredSlugs): bool
    {
        if ([] === $requiredSlugs) {
            return true;
        }

        $present = [];
        foreach ($recipe->getIngredients() as $line) {
            $present[$line->getIngredient()->getSlug()] = true;
        }

        foreach ($requiredSlugs as $slug) {
            if (!isset($present[$slug])) {
                return false;
            }
        }

        return true;
    }
}
