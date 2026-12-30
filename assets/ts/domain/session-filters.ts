import type { DietTag } from './enums';

export const GUEST_MODE_SERVINGS = 4;

export interface SessionFilters {
  diets: DietTag[];
  guestMode: boolean;
  servings: number;
}

export const filtersFromProfile = (profile: {
  defaultDiets: readonly DietTag[];
  defaultServings: number;
}): SessionFilters => ({
  diets: [...profile.defaultDiets],
  guestMode: false,
  servings: profile.defaultServings,
});

export const effectiveDiets = (filters: SessionFilters): DietTag[] =>
  filters.guestMode ? [] : filters.diets;

export const toggleDiet = (
  filters: SessionFilters,
  diet: DietTag,
): SessionFilters => ({
  ...filters,
  diets: filters.diets.includes(diet)
    ? filters.diets.filter((d) => d !== diet)
    : [...filters.diets, diet],
});

export const setGuestMode = (
  filters: SessionFilters,
  enabled: boolean,
  defaultServings: number,
): SessionFilters => ({
  ...filters,
  guestMode: enabled,
  servings: enabled ? GUEST_MODE_SERVINGS : defaultServings,
});

export const differsFromProfile = (
  filters: SessionFilters,
  profile: { defaultDiets: readonly DietTag[]; defaultServings: number },
): boolean => {
  if (filters.guestMode || filters.servings !== profile.defaultServings) {
    return true;
  }
  if (filters.diets.length !== profile.defaultDiets.length) {
    return true;
  }
  return profile.defaultDiets.some((diet) => !filters.diets.includes(diet));
};
