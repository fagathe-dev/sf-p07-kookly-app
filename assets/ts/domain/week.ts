import { MealSlotType } from './enums';

export const toIsoDate = (date: Date): string => {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
};

export const parseIsoDate = (value: string): Date => {
  const [y, m, d] = value.split('-').map(Number);
  return new Date(y ?? 1970, (m ?? 1) - 1, d ?? 1);
};

export const addDays = (date: Date, days: number): Date => {
  const next = new Date(date);
  next.setDate(next.getDate() + days);
  return next;
};

export const mondayOf = (date: Date): Date => {
  const monday = new Date(date.getFullYear(), date.getMonth(), date.getDate());
  const day = (monday.getDay() + 6) % 7;
  monday.setDate(monday.getDate() - day);
  return monday;
};

export const isoWeekLabel = (date: Date): string => {
  const target = new Date(
    Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()),
  );
  const dayNumber = (target.getUTCDay() + 6) % 7;
  target.setUTCDate(target.getUTCDate() - dayNumber + 3);
  const isoYear = target.getUTCFullYear();
  const firstThursday = new Date(Date.UTC(isoYear, 0, 4));
  const week =
    1 +
    Math.round(
      ((target.getTime() - firstThursday.getTime()) / 86_400_000 -
        3 +
        ((firstThursday.getUTCDay() + 6) % 7)) /
        7,
    );
  return `${isoYear}-W${String(week).padStart(2, '0')}`;
};

export const mondayOfIsoWeek = (label: string): Date => {
  const match = /^(\d{4})-W(\d{2})$/.exec(label);
  if (!match) return mondayOf(new Date());
  const year = Number(match[1]);
  const week = Number(match[2]);
  const jan4 = new Date(year, 0, 4);
  return addDays(mondayOf(jan4), (week - 1) * 7);
};

export const WEEK_DAYS = [
  'Lundi',
  'Mardi',
  'Mercredi',
  'Jeudi',
  'Vendredi',
  'Samedi',
  'Dimanche',
] as const;

export const weekDates = (monday: Date): string[] =>
  Array.from({ length: 7 }, (_, i) => toIsoDate(addDays(monday, i)));

export const nextMeal = (
  date: string,
  mealType: MealSlotType,
): { date: string; mealType: MealSlotType } =>
  mealType === MealSlotType.LUNCH
    ? { date, mealType: MealSlotType.DINNER }
    : { date: toIsoDate(addDays(parseIsoDate(date), 1)), mealType: MealSlotType.LUNCH };

export const leftoverServings = (
  servings: number,
  defaultServings: number,
): number => Math.max(0, servings - defaultServings);
