<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Ingredient;
use App\Entity\MealPlanSlot;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\User;
use App\Enum\IngredientAisle;
use App\Enum\MealSlotType;
use App\Enum\MeasurementUnit;
use App\Enum\RecipeCategory;
use App\Service\MealPlan\ShoppingListBuilder;
use App\Service\Recipe\RecipeScaler;
use PHPUnit\Framework\TestCase;

final class ShoppingListBuilderTest extends TestCase
{
    public function testIgnoresLeftoversScalesAndSeparatesStockFromAisles(): void
    {
        $now = new \DateTimeImmutable('2026-11-23');
        $user = new User('couple@kookly.test', createdAt: $now, username: 'couple');

        $tomato = new Ingredient('Tomate', 'tomate', IngredientAisle::PRODUCE, false, []);
        $oil = new Ingredient('Huile d\'olive', 'huile-olive', IngredientAisle::PANTRY, true, []);
        $pasta = new Ingredient('Pâtes', 'pates', IngredientAisle::GROCERY, false, []);

        $recipe = new Recipe('Pâtes tomate', 'pates-tomate', RecipeCategory::MAIN, $now);
        new RecipeIngredient($recipe, $tomato, 200, MeasurementUnit::G, true);
        new RecipeIngredient($recipe, $oil, 1, MeasurementUnit::TBSP, true);
        new RecipeIngredient($recipe, $pasta, 250, MeasurementUnit::G, true);

        $slots = [
            new MealPlanSlot($user, $now, MealSlotType::DINNER, $recipe, 4, false),
            new MealPlanSlot($user, $now->modify('+1 day'), MealSlotType::LUNCH, $recipe, 2, false),
            new MealPlanSlot($user, $now->modify('+1 day'), MealSlotType::DINNER, $recipe, 2, true), // restes : ignorés
        ];

        $builder = new ShoppingListBuilder(new RecipeScaler());
        $result = $builder->build($slots, [$pasta->getId()->toRfc4122()]);

        self::assertSame(1, $result['totalItems']);
        self::assertCount(1, $result['aisles']);
        self::assertSame('PRODUCE', $result['aisles'][0]['aisle']);
        self::assertSame(600.0, $result['aisles'][0]['items'][0]['quantity']); // 400 + 200
        self::assertSame('tomate', $result['aisles'][0]['items'][0]['slug']);

        $inStockSlugs = array_column($result['inStock'], 'slug');
        self::assertSame(['huile-olive', 'pates'], $inStockSlugs);
    }
}
