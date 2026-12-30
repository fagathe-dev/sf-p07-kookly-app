import { describe, expect, it } from 'vitest';

import type { MealPlanSlot, RecipeIngredient, RecipeSummary } from '../types';
import { isPublicDietBadge } from './enums';
import { computeRecipeMatch, formatMatch, sortByPantryMatch } from './pantry-matcher';
import {
  computeAllRecipeDiets,
  computeRecipeDiets,
  scaleIngredient,
} from './recipe-scaler';
import {
  differsFromProfile,
  effectiveDiets,
  filtersFromProfile,
  setGuestMode,
  toggleDiet,
} from './session-filters';
import { buildShoppingList } from './shopping-aggregator';
import { isoWeekLabel, mondayOfIsoWeek, nextMeal, toIsoDate } from './week';

const line = (
  id: string,
  overrides: Partial<RecipeIngredient> = {},
): RecipeIngredient => ({
  id: `line-${id}`,
  ingredientId: id,
  name: id,
  slug: id,
  aisle: 'PRODUCE',
  isPantryStaple: false,
  quantity: 100,
  unit: 'G',
  isScalable: true,
  ...overrides,
});

const recipe = (
  id: string,
  ingredients: RecipeIngredient[],
  baseServings = 2,
): RecipeSummary => ({
  id,
  slug: id,
  title: id,
  description: '',
  status: 'PUBLISHED',
  category: 'MAIN',
  difficulty: 1,
  prepTimeMinutes: 10,
  cookTimeMinutes: 10,
  baseServings,
  kcalPerServing: 300,
  isWeightLoss: false,
  imageUrl: '',
  diets: [],
  ingredients,
  notebook: null,
});

describe('scaleIngredient (parité RecipeScaler)', () => {
  it('arrondit à 0,5 près sous 10 et à l’entier au-delà', () => {
    expect(scaleIngredient(1.5, 2, 4, true)).toBe(3);
    expect(scaleIngredient(1, 3, 4, true)).toBe(1.5);
    expect(scaleIngredient(400, 2, 3, true)).toBe(600);
    expect(scaleIngredient(5.2, 2, 4, true)).toBe(10);
  });

  it('conserve la dose de base si la ligne n’est pas scalable', () => {
    expect(scaleIngredient(1, 2, 6, false)).toBe(1);
  });

  it('ne descend jamais à 0 pour une quantité positive', () => {
    expect(scaleIngredient(0.1, 4, 1, true)).toBe(0.5);
  });
});

describe('computeRecipeDiets & Halal/Casher invisibles', () => {
  it('ne considère jamais HALAL ni KOSHER comme badge public', () => {
    expect(isPublicDietBadge('HALAL')).toBe(false);
    expect(isPublicDietBadge('KOSHER')).toBe(false);
    expect(isPublicDietBadge('VEGAN')).toBe(true);
  });

  it('retourne uniquement les badges publics pour computeRecipeDiets', () => {
    expect(
      computeRecipeDiets([
        { compatibleDiets: ['VEGAN', 'GLUTEN_FREE', 'LACTOSE_FREE'] },
        { compatibleDiets: ['GLUTEN_FREE', 'LACTOSE_FREE'] },
      ]),
    ).toEqual(['GLUTEN_FREE', 'LACTOSE_FREE']);
    expect(computeRecipeDiets([])).toEqual([]);
  });

  it('exclut HALAL sur porc/alcool et KOSHER sur porc/crustacés ou viande+lait', () => {
    const chicken = {
      compatibleDiets: ['GLUTEN_FREE', 'LACTOSE_FREE'] as const,
      dietaryFlags: ['MEAT'] as const,
    };
    const cream = {
      compatibleDiets: ['GLUTEN_FREE'] as const,
      dietaryFlags: ['DAIRY'] as const,
    };
    const wine = {
      compatibleDiets: ['VEGAN', 'GLUTEN_FREE'] as const,
      dietaryFlags: ['ALCOHOL'] as const,
    };

    const chickenCream = computeAllRecipeDiets([
      { compatibleDiets: [...chicken.compatibleDiets], dietaryFlags: [...chicken.dietaryFlags] },
      { compatibleDiets: [...cream.compatibleDiets], dietaryFlags: [...cream.dietaryFlags] },
    ]);
    expect(chickenCream).toContain('HALAL');
    expect(chickenCream).not.toContain('KOSHER');

    const withWine = computeAllRecipeDiets([
      { compatibleDiets: [...wine.compatibleDiets], dietaryFlags: [...wine.dietaryFlags] },
    ]);
    expect(withWine).not.toContain('HALAL');
    expect(withWine).toContain('KOSHER');
  });
});

describe('computeRecipeMatch', () => {
  const r = recipe('r1', [
    line('avocat'),
    line('mangue'),
    line('sel', { isPantryStaple: true }),
  ]);

  it('ignore les produits de placard', () => {
    const match = computeRecipeMatch(r, new Set(['avocat', 'mangue']));
    expect(match.isReady).toBe(true);
    expect(match.total).toBe(2);
    expect(formatMatch(match)).toBe('100 % prêt');
  });

  it('liste les ingrédients manquants et trie par score décroissant', () => {
    const match = computeRecipeMatch(r, new Set(['avocat']));
    expect(match.ratio).toBe(0.5);
    expect(match.missing.map((m) => m.ingredientId)).toEqual(['mangue']);
    expect(formatMatch(match)).toBe('1/2 ingrédients');

    const sorted = sortByPantryMatch(
      [r, recipe('r2', [line('avocat')])],
      new Set(['avocat']),
    );
    expect(sorted.map((s) => s.recipe.id)).toEqual(['r2', 'r1']);
  });
});

describe('buildShoppingList (parité ShoppingListBuilder)', () => {
  const tomato = line('tomate', { quantity: 200 });
  const oil = line('huile', {
    isPantryStaple: true,
    aisle: 'PANTRY',
    unit: 'TBSP',
    quantity: 1,
  });
  const pasta = line('pates', { aisle: 'GROCERY', quantity: 250 });
  const r1 = recipe('r1', [tomato, oil, pasta]);
  const slot = (
    id: string,
    servings: number,
    isLeftover = false,
  ): MealPlanSlot => ({
    id,
    date: '2026-11-23',
    mealType: 'DINNER',
    servings,
    isLeftover,
    recipe: r1,
  });

  it('ignore les restes, met à l’échelle et somme par (ingrédient, unité)', () => {
    const list = buildShoppingList(
      [slot('a', 4), slot('b', 2), slot('c', 2, true)],
      new Set(),
    );
    const items = list.aisles.flatMap((g) => g.items);
    expect(items.find((i) => i.ingredientId === 'tomate')?.quantity).toBe(600);
    expect(items.find((i) => i.ingredientId === 'pates')?.quantity).toBe(750);
  });

  it('sépare les articles en stock et regroupe le reste par rayon', () => {
    const list = buildShoppingList([slot('a', 2)], new Set(['pates']));
    expect(list.inStock.map((i) => i.ingredientId).sort()).toEqual([
      'huile',
      'pates',
    ]);
    expect(list.aisles).toEqual([
      {
        aisle: 'PRODUCE',
        items: [expect.objectContaining({ ingredientId: 'tomate' })],
      },
    ]);
    expect(list.totalItems).toBe(1);
  });
});

describe('semaine ISO & filtres de session', () => {
  it('calcule le libellé YYYY-Www, le lundi et le repas suivant', () => {
    expect(isoWeekLabel(new Date(2026, 10, 27))).toBe('2026-W48');
    expect(isoWeekLabel(new Date(2021, 0, 3))).toBe('2020-W53');
    expect(toIsoDate(mondayOfIsoWeek('2026-W48'))).toBe('2026-11-23');
    expect(nextMeal('2026-11-23', 'LUNCH')).toEqual({
      date: '2026-11-23',
      mealType: 'DINNER',
    });
    expect(nextMeal('2026-11-29', 'DINNER')).toEqual({
      date: '2026-11-30',
      mealType: 'LUNCH',
    });
  });

  it('gère les filtres de session et le Mode Invités', () => {
    const profile = {
      defaultDiets: ['VEGAN', 'HALAL'] as const,
      defaultServings: 2,
    };
    const base = filtersFromProfile(profile);
    expect(differsFromProfile(base, profile)).toBe(false);
    expect(differsFromProfile(toggleDiet(base, 'VEGAN'), profile)).toBe(true);

    const guests = setGuestMode(base, true, 2);
    expect(effectiveDiets(guests)).toEqual([]);
    expect(guests.servings).toBe(4);
  });
});
