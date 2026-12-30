// =============================================================================
// recipe-show.ts — Sélecteur de portions (− / +) et recalcul instantané
// -----------------------------------------------------------------------------
// Met à jour toutes les quantités [data-kk-ingredient-qty] (fiche + Mode Cuisine),
// le total calorique [data-kk-total-kcal] et l'indicateur de parts du Mode Cuisine
// en respectant strictement l'arrondi Kookly (parité RecipeScaler ↔ scaleIngredient).
// =============================================================================

import { formatQuantity, scaleIngredient, totalKcal } from '../domain/recipe-scaler';

const MIN_SERVINGS = 1;
const MAX_SERVINGS = 20;

export const mountRecipeShow = (): void => {
  const stepper = document.querySelector<HTMLElement>('[data-kk-servings-stepper]');
  if (!stepper) return;

  const baseServings = Math.max(1, Number(stepper.dataset['baseServings'] ?? '2'));
  const kcalPerServing = Math.max(0, Number(stepper.dataset['kcalPerServing'] ?? '0'));
  let currentServings = Math.min(
    MAX_SERVINGS,
    Math.max(MIN_SERVINGS, Number(stepper.dataset['servings'] ?? String(baseServings))),
  );

  const output = stepper.querySelector<HTMLElement>('[data-kk-servings-output]');
  const decBtn = stepper.querySelector<HTMLButtonElement>('[data-kk-servings-dec]');
  const incBtn = stepper.querySelector<HTMLButtonElement>('[data-kk-servings-inc]');
  const totalKcalEl = document.querySelector<HTMLElement>('[data-kk-total-kcal]');
  const cookingServingsEl = document.querySelector<HTMLElement>('[data-kk-cooking-servings]');

  const applyServings = (next: number): void => {
    currentServings = Math.min(MAX_SERVINGS, Math.max(MIN_SERVINGS, next));
    stepper.dataset['servings'] = String(currentServings);

    if (output) {
      output.textContent = `${currentServings} ${currentServings > 1 ? 'parts' : 'part'}`;
    }
    if (decBtn) decBtn.disabled = currentServings <= MIN_SERVINGS;
    if (incBtn) incBtn.disabled = currentServings >= MAX_SERVINGS;
    if (totalKcalEl) {
      totalKcalEl.textContent = String(totalKcal(kcalPerServing, currentServings));
    }
    if (cookingServingsEl) {
      cookingServingsEl.textContent = String(currentServings);
    }

    document.querySelectorAll<HTMLElement>('[data-kk-ingredient-qty]').forEach((node) => {
      const baseQty = Number(node.dataset['baseQty'] ?? '0');
      const isScalable = node.dataset['scalable'] !== '0';
      const unitLabel = (node.dataset['unitLabel'] ?? '').trim();
      const scaled = scaleIngredient(baseQty, baseServings, currentServings, isScalable);
      node.textContent = unitLabel !== '' ? `${formatQuantity(scaled)} ${unitLabel}` : formatQuantity(scaled);
    });
  };

  decBtn?.addEventListener('click', () => {
    applyServings(currentServings - 1);
  });
  incBtn?.addEventListener('click', () => {
    applyServings(currentServings + 1);
  });

  applyServings(currentServings);
};
