<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\IngredientFlag;
use App\Enum\MeasurementUnit;
use App\Enum\RecipeCategory;
use App\Service\Recipe\RecipeDietResolver;
use PHPUnit\Framework\TestCase;

final class DietTagAndResolverTest extends TestCase
{
    public function testHalalAndKosherAreNeverPublicBadges(): void
    {
        self::assertFalse(DietTag::HALAL->isPublicBadge());
        self::assertFalse(DietTag::KOSHER->isPublicBadge());
        self::assertTrue(DietTag::VEGAN->isPublicBadge());
        self::assertTrue(DietTag::GLUTEN_FREE->isPublicBadge());
        self::assertTrue(DietTag::LACTOSE_FREE->isPublicBadge());
        self::assertTrue(DietTag::LEGUME_FREE->isPublicBadge());
        self::assertTrue(DietTag::MUSHROOM_FREE->isPublicBadge());

        self::assertNotContains('HALAL', DietTag::publicValues());
        self::assertNotContains('KOSHER', DietTag::publicValues());
    }

    public function testPlantBasedRecipeIsHalalKosherAndPublicBadgesOnlyReturnPublicDiets(): void
    {
        $resolver = new RecipeDietResolver();
        $avocado = new Ingredient('Avocat', 'avocat', IngredientAisle::PRODUCE, false, [DietTag::VEGAN, DietTag::GLUTEN_FREE, DietTag::LACTOSE_FREE]);
        $lemon = new Ingredient('Citron', 'citron', IngredientAisle::PRODUCE, false, [DietTag::VEGAN, DietTag::GLUTEN_FREE]);

        $recipe = $this->makeRecipe([$avocado, $lemon]);
        $all = $resolver->forRecipe($recipe);
        $public = $resolver->publicBadgesForRecipe($recipe);

        self::assertSame([DietTag::VEGAN, DietTag::GLUTEN_FREE, DietTag::HALAL, DietTag::KOSHER], $all);
        self::assertSame([DietTag::VEGAN, DietTag::GLUTEN_FREE], $public);
    }

    public function testPorkExcludesBothHalalAndKosher(): void
    {
        $resolver = new RecipeDietResolver();
        $pork = new Ingredient('Lardons', 'lardons', IngredientAisle::PROTEIN, false, [DietTag::GLUTEN_FREE, DietTag::LACTOSE_FREE], null, [IngredientFlag::PORK, IngredientFlag::MEAT]);

        $diets = $resolver->forIngredients([$pork]);
        self::assertNotContains(DietTag::HALAL, $diets);
        self::assertNotContains(DietTag::KOSHER, $diets);
    }

    public function testAlcoholExcludesHalalButAllowsKosher(): void
    {
        $resolver = new RecipeDietResolver();
        $wine = new Ingredient('Vin blanc', 'vin-blanc', IngredientAisle::PANTRY, false, [DietTag::VEGAN, DietTag::GLUTEN_FREE], null, [IngredientFlag::ALCOHOL]);

        $diets = $resolver->forIngredients([$wine]);
        self::assertNotContains(DietTag::HALAL, $diets);
        self::assertContains(DietTag::KOSHER, $diets);
    }

    public function testShellfishExcludesKosherButAllowsHalal(): void
    {
        $resolver = new RecipeDietResolver();
        $shrimp = new Ingredient('Crevettes', 'crevettes', IngredientAisle::PROTEIN, false, [DietTag::GLUTEN_FREE, DietTag::LACTOSE_FREE], null, [IngredientFlag::SHELLFISH]);

        $diets = $resolver->forIngredients([$shrimp]);
        self::assertContains(DietTag::HALAL, $diets);
        self::assertNotContains(DietTag::KOSHER, $diets);
    }

    public function testMeatCombinedWithDairyExcludesKosherButAllowsHalal(): void
    {
        $resolver = new RecipeDietResolver();
        $chicken = new Ingredient('Poulet', 'poulet', IngredientAisle::PROTEIN, false, [DietTag::GLUTEN_FREE, DietTag::LACTOSE_FREE], null, [IngredientFlag::MEAT]);
        $cream = new Ingredient('Crème', 'creme', IngredientAisle::FRESH, false, [DietTag::GLUTEN_FREE], null, [IngredientFlag::DAIRY]);

        self::assertContains(DietTag::KOSHER, $resolver->forIngredients([$chicken]));
        self::assertContains(DietTag::KOSHER, $resolver->forIngredients([$cream]));

        $combined = $resolver->forIngredients([$chicken, $cream]);
        self::assertContains(DietTag::HALAL, $combined);
        self::assertNotContains(DietTag::KOSHER, $combined);
    }

    public function testEmptyRecipeHasNoDiets(): void
    {
        $resolver = new RecipeDietResolver();
        self::assertSame([], $resolver->forIngredients([]));
    }

    /**
     * @param list<Ingredient> $ingredients
     */
    private function makeRecipe(array $ingredients): Recipe
    {
        $recipe = new Recipe('Test', 'test', RecipeCategory::MAIN, new \DateTimeImmutable());
        foreach ($ingredients as $ingredient) {
            new RecipeIngredient($recipe, $ingredient, 100, MeasurementUnit::G, true);
        }

        return $recipe;
    }
}
