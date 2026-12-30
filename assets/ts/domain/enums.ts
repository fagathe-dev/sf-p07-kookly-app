/**
 * Miroir strict des enums PHP (`src/Enum/`).
 * Objets `as const` + types union.
 */

export const DietTag = {
  VEGAN: 'VEGAN',
  GLUTEN_FREE: 'GLUTEN_FREE',
  LACTOSE_FREE: 'LACTOSE_FREE',
  LEGUME_FREE: 'LEGUME_FREE',
  MUSHROOM_FREE: 'MUSHROOM_FREE',
  HALAL: 'HALAL',
  KOSHER: 'KOSHER',
} as const;
export type DietTag = (typeof DietTag)[keyof typeof DietTag];

export const PUBLIC_DIETS = [
  DietTag.VEGAN,
  DietTag.GLUTEN_FREE,
  DietTag.LACTOSE_FREE,
  DietTag.LEGUME_FREE,
  DietTag.MUSHROOM_FREE,
] as const;
export type PublicDietTag = (typeof PUBLIC_DIETS)[number];

export const INVISIBLE_DIETS = [DietTag.HALAL, DietTag.KOSHER] as const;

/** Miroir de `DietTag::isPublicBadge()` : HALAL et KOSHER ne sont jamais affichés en badge recette. */
export const isPublicDietBadge = (diet: DietTag): diet is PublicDietTag =>
  diet !== DietTag.HALAL && diet !== DietTag.KOSHER;

export const IngredientFlag = {
  PORK: 'PORK',
  ALCOHOL: 'ALCOHOL',
  SHELLFISH: 'SHELLFISH',
  MEAT: 'MEAT',
  DAIRY: 'DAIRY',
} as const;
export type IngredientFlag = (typeof IngredientFlag)[keyof typeof IngredientFlag];

export const IngredientAisle = {
  PRODUCE: 'PRODUCE',
  GROCERY: 'GROCERY',
  FRESH: 'FRESH',
  PROTEIN: 'PROTEIN',
  PANTRY: 'PANTRY',
} as const;
export type IngredientAisle = (typeof IngredientAisle)[keyof typeof IngredientAisle];

export const RecipePublishStatus = {
  DRAFT: 'DRAFT',
  PUBLISHED: 'PUBLISHED',
} as const;
export type RecipePublishStatus =
  (typeof RecipePublishStatus)[keyof typeof RecipePublishStatus];

export const RecipeCategory = {
  STARTER: 'STARTER',
  MAIN: 'MAIN',
  DESSERT: 'DESSERT',
  PASTRY: 'PASTRY',
} as const;
export type RecipeCategory = (typeof RecipeCategory)[keyof typeof RecipeCategory];

export const MeasurementUnit = {
  G: 'G',
  ML: 'ML',
  PIECE: 'PIECE',
  TBSP: 'TBSP',
  TSP: 'TSP',
  PINCH: 'PINCH',
} as const;
export type MeasurementUnit = (typeof MeasurementUnit)[keyof typeof MeasurementUnit];

export const UserRecipeStatus = {
  BOOKMARKED: 'BOOKMARKED',
  COOKED: 'COOKED',
} as const;
export type UserRecipeStatus =
  (typeof UserRecipeStatus)[keyof typeof UserRecipeStatus];

export const MealSlotType = {
  LUNCH: 'LUNCH',
  DINNER: 'DINNER',
  BAKING: 'BAKING',
} as const;
export type MealSlotType = (typeof MealSlotType)[keyof typeof MealSlotType];

export const NutritionalGoal = {
  BALANCE: 'BALANCE',
  WEIGHT_LOSS: 'WEIGHT_LOSS',
  MUSCLE_GAIN: 'MUSCLE_GAIN',
} as const;
export type NutritionalGoal = (typeof NutritionalGoal)[keyof typeof NutritionalGoal];

export const ALL_DIETS: readonly DietTag[] = Object.values(DietTag);
export const ALL_FLAGS: readonly IngredientFlag[] = Object.values(IngredientFlag);
export const ALL_AISLES: readonly IngredientAisle[] = Object.values(IngredientAisle);
export const ALL_UNITS: readonly MeasurementUnit[] = Object.values(MeasurementUnit);
export const ALL_CATEGORIES: readonly RecipeCategory[] = Object.values(RecipeCategory);

/** Raccourci « Profil Couple » de l'onboarding. */
export const COUPLE_PROFILE_DIETS: readonly DietTag[] = [
  DietTag.VEGAN,
  DietTag.GLUTEN_FREE,
  DietTag.LACTOSE_FREE,
];

export const DIET_LABELS: Record<DietTag, string> = {
  VEGAN: 'Vegan',
  GLUTEN_FREE: 'Sans gluten',
  LACTOSE_FREE: 'Sans lactose',
  LEGUME_FREE: 'Sans légumineuses',
  MUSHROOM_FREE: 'Sans champignons',
  HALAL: 'Halal',
  KOSHER: 'Casher',
};

export const FLAG_LABELS: Record<IngredientFlag, string> = {
  PORK: 'Porc',
  ALCOHOL: 'Alcool',
  SHELLFISH: 'Crustacés & mollusques',
  MEAT: 'Viande',
  DAIRY: 'Produit laitier',
};

export const AISLE_LABELS: Record<IngredientAisle, string> = {
  PRODUCE: 'Fruits & légumes',
  GROCERY: 'Épicerie',
  FRESH: 'Frais',
  PROTEIN: 'Protéines',
  PANTRY: 'Placard',
};

export const CATEGORY_LABELS: Record<RecipeCategory, string> = {
  STARTER: 'Entrées',
  MAIN: 'Plats',
  DESSERT: 'Gâteaux & Desserts',
  PASTRY: 'Pâtes & Boulangerie',
};

export const CATEGORY_SINGULAR_LABELS: Record<RecipeCategory, string> = {
  STARTER: 'Entrée',
  MAIN: 'Plat',
  DESSERT: 'Gâteau & Dessert',
  PASTRY: 'Pâte & Boulangerie',
};

export const UNIT_LABELS: Record<MeasurementUnit, string> = {
  G: 'g',
  ML: 'ml',
  PIECE: 'pièce(s)',
  TBSP: 'c. à soupe',
  TSP: 'c. à café',
  PINCH: 'pincée(s)',
};

export const MEAL_SLOT_LABELS: Record<MealSlotType, string> = {
  LUNCH: 'Déjeuner',
  DINNER: 'Dîner',
  BAKING: 'Gâteaux de la semaine',
};

export const GOAL_LABELS: Record<NutritionalGoal, string> = {
  BALANCE: 'Équilibre',
  WEIGHT_LOSS: 'Perte de poids',
  MUSCLE_GAIN: 'Prise de muscle',
};

export const STATUS_LABELS: Record<RecipePublishStatus, string> = {
  DRAFT: 'Brouillon',
  PUBLISHED: 'Publiée',
};

export const NOTEBOOK_STATUS_LABELS: Record<UserRecipeStatus, string> = {
  BOOKMARKED: 'À tester',
  COOKED: 'Déjà fait',
};
