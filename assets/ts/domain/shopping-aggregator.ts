import type { GroupedShoppingList, MealPlanSlot, ShoppingItem } from '../types';
import { ALL_AISLES } from './enums';
import { roundQuantity, scaleIngredient } from './recipe-scaler';

export interface BuildShoppingListOptions {
  treatStaplesAsStocked?: boolean;
}

/**
 * Liste de courses (miroir strict de `App\Service\MealPlan\ShoppingListBuilder`).
 */
export const buildShoppingList = (
  slots: readonly MealPlanSlot[],
  pantryIds: ReadonlySet<string>,
  { treatStaplesAsStocked = true }: BuildShoppingListOptions = {},
): GroupedShoppingList => {
  const items = new Map<string, ShoppingItem>();

  for (const slot of slots) {
    if (slot.isLeftover) continue;
    const { recipe } = slot;

    for (const line of recipe.ingredients) {
      const key = `${line.ingredientId}|${line.unit}`;
      const quantity = scaleIngredient(
        line.quantity,
        recipe.baseServings,
        slot.servings,
        line.isScalable,
      );
      const item = items.get(key) ?? {
        ingredientId: line.ingredientId,
        slug: line.slug,
        name: line.name,
        aisle: line.aisle,
        unit: line.unit,
        quantity: 0,
        isPantryStaple: line.isPantryStaple,
        recipeIds: [],
      };
      item.quantity += quantity;
      if (!item.recipeIds.includes(recipe.id)) item.recipeIds.push(recipe.id);
      items.set(key, item);
    }
  }

  const byName = (a: ShoppingItem, b: ShoppingItem): number =>
    a.name.localeCompare(b.name, 'fr');
  const inStock: ShoppingItem[] = [];
  const toBuy: ShoppingItem[] = [];

  for (const item of items.values()) {
    const rounded = { ...item, quantity: roundQuantity(item.quantity) };
    const stocked =
      pantryIds.has(item.ingredientId) ||
      (treatStaplesAsStocked && item.isPantryStaple);
    (stocked ? inStock : toBuy).push(rounded);
  }

  const aisles = ALL_AISLES.map((aisle) => ({
    aisle,
    items: toBuy.filter((item) => item.aisle === aisle).sort(byName),
  })).filter((group) => group.items.length > 0);

  return {
    aisles,
    inStock: inStock.sort(byName),
    totalItems: toBuy.length,
  };
};

export const shoppingItemKey = (
  item: Pick<ShoppingItem, 'ingredientId' | 'unit'>,
): string => `${item.ingredientId}|${item.unit}`;
