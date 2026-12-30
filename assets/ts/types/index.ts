import type {
  DietTag,
  IngredientAisle,
  IngredientFlag,
  MealSlotType,
  MeasurementUnit,
  NutritionalGoal,
  PublicDietTag,
  RecipeCategory,
  RecipePublishStatus,
  UserRecipeStatus,
} from '../domain/enums';

export interface Ingredient {
  id: string;
  name: string;
  slug: string;
  aisle: IngredientAisle;
  isPantryStaple: boolean;
  compatibleDiets: PublicDietTag[];
  dietaryFlags: IngredientFlag[];
  usageCount?: number;
  icon?: string | null;
}

export interface RecipeIngredient {
  id: string;
  ingredientId: string;
  name: string;
  slug: string;
  aisle: IngredientAisle;
  isPantryStaple: boolean;
  quantity: number;
  unit: MeasurementUnit;
  isScalable: boolean;
  alternatives?: string | null;
}

export interface RecipeStep {
  order: number;
  instruction: string;
  durationMinutes?: number;
}

export interface NotebookEntry {
  status: UserRecipeStatus;
  rating: number | null;
  personalNote: string | null;
  cookedCount: number;
  lastCookedAt: string | null;
  tagIds: string[];
}

export interface RecipeSummary {
  id: string;
  slug: string;
  title: string;
  description: string;
  status: RecipePublishStatus;
  category: RecipeCategory;
  difficulty: number;
  prepTimeMinutes: number;
  cookTimeMinutes: number;
  baseServings: number;
  kcalPerServing: number;
  isWeightLoss: boolean;
  imageUrl: string | null;
  /** Uniquement les badges publics (jamais HALAL ni KOSHER). */
  diets: PublicDietTag[];
  ingredients: RecipeIngredient[];
  notebook: NotebookEntry | null;
}

export interface Recipe extends RecipeSummary {
  steps: RecipeStep[];
  createdAt: string;
  updatedAt: string;
}

export interface UserTag {
  id: string;
  label: string;
  colorHex: string;
}

export interface UserProfile {
  id: string;
  username: string;
  email: string;
  roles: string[];
  firstname: string | null;
  lastname: string | null;
  displayName: string;
  avatarUrl: string | null;
  isVerified: boolean;
  defaultServings: number;
  nutritionalGoal: NutritionalGoal;
  defaultDiets: DietTag[];
  excludedIngredientIds: string[];
  onboardingCompleted: boolean;
  tags: UserTag[];
  pantry: string[];
}

export interface MealPlanSlot {
  id: string;
  date: string;
  mealType: MealSlotType;
  servings: number;
  isLeftover: boolean;
  recipe: RecipeSummary;
}

export interface WeekMealPlan {
  week: string;
  startDate: string;
  endDate: string;
  slots: MealPlanSlot[];
}

export interface ShoppingItem {
  ingredientId: string;
  slug?: string;
  name: string;
  aisle: IngredientAisle;
  unit: MeasurementUnit;
  quantity: number;
  isPantryStaple: boolean;
  recipeIds: string[];
}

export interface ShoppingAisleGroup {
  aisle: IngredientAisle;
  items: ShoppingItem[];
}

export interface GroupedShoppingList {
  aisles: ShoppingAisleGroup[];
  inStock: ShoppingItem[];
  totalItems: number;
}
