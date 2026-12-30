import type { RecipeIngredient, RecipeSummary } from '../types';

export interface MatchResult {
  recipeId: string;
  total: number;
  available: number;
  ratio: number;
  isReady: boolean;
  missing: RecipeIngredient[];
}

export const computeRecipeMatch = (
  recipe: Pick<RecipeSummary, 'id' | 'ingredients'>,
  pantryIds: ReadonlySet<string>,
): MatchResult => {
  const seen = new Set<string>();
  const counted = recipe.ingredients.filter((line) => {
    if (line.isPantryStaple || seen.has(line.ingredientId)) return false;
    seen.add(line.ingredientId);
    return true;
  });
  const missing = counted.filter((line) => !pantryIds.has(line.ingredientId));
  const total = counted.length;
  const available = total - missing.length;
  const ratio = total === 0 ? 1 : available / total;

  return {
    recipeId: recipe.id,
    total,
    available,
    ratio,
    isReady: missing.length === 0,
    missing,
  };
};

export const formatMatch = (match: MatchResult): string =>
  match.isReady ? '100 % prêt' : `${match.available}/${match.total} ingrédients`;

export const sortByPantryMatch = <
  T extends Pick<RecipeSummary, 'id' | 'ingredients' | 'title'>,
>(
  recipes: readonly T[],
  pantryIds: ReadonlySet<string>,
): { recipe: T; match: MatchResult }[] =>
  recipes
    .map((recipe) => ({ recipe, match: computeRecipeMatch(recipe, pantryIds) }))
    .sort(
      (a, b) =>
        b.match.ratio - a.match.ratio ||
        a.match.missing.length - b.match.missing.length ||
        a.recipe.title.localeCompare(b.recipe.title, 'fr'),
    );
