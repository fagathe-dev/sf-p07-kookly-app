import type { Ingredient } from '../types';
import {
  ALL_DIETS,
  DietTag,
  IngredientFlag,
  PUBLIC_DIETS,
  type PublicDietTag,
} from './enums';

/**
 * Arrondi Kookly : 0,5 près sous 10 (jamais 0 pour une quantité positive), entier au-delà.
 * Miroir strict de `App\Service\Recipe\RecipeScaler::round()`.
 */
export const roundQuantity = (value: number): number => {
  if (value <= 0) return 0;
  if (value < 10) return Math.max(0.5, Math.round(value * 2) / 2);
  return Math.round(value);
};

/**
 * Proportionnalité d'une quantité selon le nombre de parts.
 * Si `isScalable === false`, la dose de base est conservée.
 */
export const scaleIngredient = (
  qty: number,
  baseServings: number,
  targetServings: number,
  isScalable: boolean,
): number => {
  if (!isScalable || baseServings <= 0 || targetServings === baseServings) return qty;
  return roundQuantity((qty * targetServings) / baseServings);
};

export const totalKcal = (kcalPerServing: number, servings: number): number =>
  Math.round(kcalPerServing * Math.max(0, servings));

/**
 * Badges publics compatibles d'une recette : intersection des `compatibleDiets` publics
 * (jamais HALAL ni KOSHER). Miroir de `RecipeDietResolver::publicBadgesForRecipe()`.
 */
export const computeRecipeDiets = (
  ingredients: readonly Pick<Ingredient, 'compatibleDiets'>[],
): PublicDietTag[] => {
  if (ingredients.length === 0) return [];
  return PUBLIC_DIETS.filter((diet) =>
    ingredients.every((ingredient) => ingredient.compatibleDiets.includes(diet)),
  );
};

/**
 * Déduction complète incluant les filtres invisibles HALAL et KOSHER à partir de `dietaryFlags`
 * (miroir de `RecipeDietResolver::forIngredients()`).
 */
export const computeAllRecipeDiets = (
  ingredients: readonly Pick<Ingredient, 'compatibleDiets' | 'dietaryFlags'>[],
): DietTag[] => {
  if (ingredients.length === 0) return [];

  const publicDiets = computeRecipeDiets(ingredients);
  const hasPork = ingredients.some((i) => i.dietaryFlags.includes(IngredientFlag.PORK));
  const hasAlcohol = ingredients.some((i) =>
    i.dietaryFlags.includes(IngredientFlag.ALCOHOL),
  );
  const hasShellfish = ingredients.some((i) =>
    i.dietaryFlags.includes(IngredientFlag.SHELLFISH),
  );
  const hasMeat = ingredients.some((i) => i.dietaryFlags.includes(IngredientFlag.MEAT));
  const hasDairy = ingredients.some((i) => i.dietaryFlags.includes(IngredientFlag.DAIRY));

  const resolved = new Set<DietTag>(publicDiets);
  if (!hasPork && !hasAlcohol) resolved.add(DietTag.HALAL);
  if (!hasPork && !hasShellfish && !(hasMeat && hasDairy)) resolved.add(DietTag.KOSHER);

  return ALL_DIETS.filter((diet) => resolved.has(diet));
};

export const formatQuantity = (value: number): string =>
  new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(value);
