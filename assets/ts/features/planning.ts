// =============================================================================
// planning.ts — Semainier ISO, report des restes, liste de courses & transfert frigo
// =============================================================================

import { escapeHtml } from 'core-ts';
import { api, getErrorMessage } from '../api/client';
import type { MealSlotType } from '../domain/enums';
import type { MealPlanSlot, RecipeSummary } from '../types';

interface MatchResponse {
  items: RecipeSummary[];
}

const parseStringArray = (raw: string | undefined): string[] => {
  if (!raw) return [];
  try {
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed)
      ? parsed.filter((v): v is string => typeof v === 'string')
      : [];
  } catch {
    return [];
  }
};

const parsePreselectedRecipe = (raw: string | undefined): RecipeSummary | null => {
  if (!raw) return null;
  try {
    const parsed: unknown = JSON.parse(raw);
    return typeof parsed === 'object' && parsed !== null
      ? (parsed as RecipeSummary)
      : null;
  } catch {
    return null;
  }
};

export const mountPlanning = (): void => {
  const root = document.querySelector<HTMLElement>('[data-kk-planning-root]');
  if (!root) return;

  const week = root.dataset['week'] ?? '';
  const defaultServings = Math.max(1, Number(root.dataset['defaultServings'] ?? '2'));
  let pantryIds = parseStringArray(root.dataset['pantry']);

  const errorEl = root.querySelector<HTMLElement>('[data-kk-planning-error]');
  const dialog = root.querySelector<HTMLDialogElement>('[data-kk-slot-dialog]');
  const dateSelect = root.querySelector<HTMLSelectElement>('[data-kk-slot-date]');
  const mealTypeSelect = root.querySelector<HTMLSelectElement>(
    '[data-kk-slot-meal-type]',
  );
  const servingsInput = root.querySelector<HTMLInputElement>('[data-kk-slot-servings]');
  const searchInput = root.querySelector<HTMLInputElement>('[data-kk-slot-search]');
  const resultsList = root.querySelector<HTMLUListElement>('[data-kk-slot-results]');
  const transferBtn = root.querySelector<HTMLButtonElement>('[data-kk-transfer-pantry]');

  let searchDebounce: number | null = null;

  const showError = (message: string | null): void => {
    if (!errorEl) return;
    errorEl.textContent = message ?? '';
    errorEl.hidden = message === null;
  };

  const reloadWeek = (): void => {
    window.location.assign(`/mon-espace/planning?week=${encodeURIComponent(week)}`);
  };

  // Bascule mobile Semainier / Courses
  root.querySelectorAll<HTMLButtonElement>('[data-kk-plan-tab]').forEach((tabBtn) => {
    tabBtn.addEventListener('click', () => {
      const target = tabBtn.dataset['kkPlanTab'];
      root.querySelectorAll<HTMLButtonElement>('[data-kk-plan-tab]').forEach((btn) => {
        const active = btn === tabBtn;
        btn.classList.toggle('btn-primary', active);
        btn.classList.toggle('btn-outline-secondary', !active);
      });
      root.querySelectorAll<HTMLElement>('[data-kk-plan-pane]').forEach((pane) => {
        pane.classList.toggle('kk-narrow-hidden', pane.dataset['kkPlanPane'] !== target);
      });
    });
  });

  const renderCandidateRecipes = (recipes: readonly RecipeSummary[]): void => {
    if (!resultsList) return;
    if (recipes.length === 0) {
      resultsList.innerHTML =
        '<li><p class="kk-muted">Aucune recette trouvée pour cette recherche.</p></li>';
      return;
    }

    resultsList.innerHTML = recipes
      .slice(0, 24)
      .map(
        (recipe) => `<li>
          <button type="button" data-kk-pick-recipe="${escapeHtml(recipe.id)}">
            <div>
              <strong>${escapeHtml(recipe.title)}</strong>
              <div class="kk-muted" style="font-size: 0.8125rem;">
                ${recipe.prepTimeMinutes + recipe.cookTimeMinutes} min · ${recipe.kcalPerServing} kcal/part
              </div>
            </div>
          </button>
        </li>`,
      )
      .join('');
  };

  const searchRecipes = async (q: string): Promise<void> => {
    try {
      const res = await api.get<MatchResponse>('/recipes/match', { q });
      renderCandidateRecipes(res.items);
    } catch (err: unknown) {
      showError(getErrorMessage(err));
    }
  };

  const saveSlot = async (recipeId: string): Promise<void> => {
    showError(null);
    const date = dateSelect?.value ?? '';
    const mealType = (mealTypeSelect?.value ?? 'DINNER') as MealSlotType;
    const servings = Math.max(
      1,
      Math.min(24, Number(servingsInput?.value ?? String(defaultServings))),
    );

    try {
      await api.post<MealPlanSlot>('/meal-plan/slots', {
        date,
        mealType,
        recipeId,
        servings,
        isLeftover: false,
      });
      dialog?.close();
      reloadWeek();
    } catch (err: unknown) {
      showError(getErrorMessage(err));
    }
  };

  resultsList?.addEventListener('click', (event) => {
    const pickBtn = (event.target as Element | null)?.closest<HTMLButtonElement>(
      '[data-kk-pick-recipe]',
    );
    const recipeId = pickBtn?.dataset['kkPickRecipe'];
    if (recipeId) {
      void saveSlot(recipeId);
    }
  });

  root.addEventListener('click', (event) => {
    const target = event.target as Element | null;

    const addBtn = target?.closest<HTMLElement>('[data-kk-slot-add]');
    if (addBtn) {
      const date = addBtn.dataset['date'];
      const mealType = addBtn.dataset['mealType'];
      if (date && dateSelect) dateSelect.value = date;
      if (mealType && mealTypeSelect) mealTypeSelect.value = mealType;
      if (servingsInput) servingsInput.value = String(defaultServings);
      dialog?.showModal();
      void searchRecipes(searchInput?.value.trim() ?? '');
      return;
    }

    const leftoverBtn = target?.closest<HTMLButtonElement>('[data-kk-slot-leftover]');
    if (leftoverBtn) {
      const slotId = leftoverBtn.dataset['kkSlotLeftover'];
      if (!slotId) return;
      leftoverBtn.disabled = true;
      showError(null);
      void api
        .post(`/meal-plan/slots/${slotId}/duplicate-leftover`)
        .then(() => {
          reloadWeek();
        })
        .catch((err: unknown) => {
          showError(getErrorMessage(err));
          leftoverBtn.disabled = false;
        });
      return;
    }

    const deleteBtn = target?.closest<HTMLButtonElement>('[data-kk-slot-delete]');
    if (deleteBtn) {
      const slotId = deleteBtn.dataset['kkSlotDelete'];
      if (!slotId) return;
      deleteBtn.disabled = true;
      showError(null);
      void api
        .delete(`/meal-plan/slots/${slotId}`)
        .then(() => {
          reloadWeek();
        })
        .catch((err: unknown) => {
          showError(getErrorMessage(err));
          deleteBtn.disabled = false;
        });
    }
  });

  dialog?.querySelectorAll<HTMLElement>('[data-kk-dialog-close]').forEach((btn) => {
    btn.addEventListener('click', () => {
      dialog.close();
    });
  });

  searchInput?.addEventListener('input', () => {
    if (searchDebounce !== null) window.clearTimeout(searchDebounce);
    searchDebounce = window.setTimeout(() => {
      void searchRecipes(searchInput.value.trim());
    }, 250);
  });

  // Liste de courses : cases à cocher & transfert vers Mon Frigo
  const syncTransferVisibility = (): void => {
    const checked = root.querySelectorAll<HTMLInputElement>(
      '[data-kk-shop-check]:checked',
    );
    if (transferBtn) {
      transferBtn.hidden = checked.length === 0;
      transferBtn.textContent = `Transférer ${checked.length} achat${checked.length > 1 ? 's' : ''} dans mon Frigo`;
    }
  };

  root.querySelectorAll<HTMLInputElement>('[data-kk-shop-check]').forEach((cb) => {
    cb.addEventListener('change', () => {
      cb.closest('label')?.classList.toggle('is-done', cb.checked);
      syncTransferVisibility();
    });
  });

  transferBtn?.addEventListener('click', () => {
    const checkedIds = [
      ...root.querySelectorAll<HTMLInputElement>('[data-kk-shop-check]:checked'),
    ].map((cb) => cb.value);
    if (checkedIds.length === 0) return;

    transferBtn.disabled = true;
    const merged = [...new Set([...pantryIds, ...checkedIds])];
    void api
      .put('/me/pantry', { ingredientIds: merged })
      .then(() => {
        pantryIds = merged;
        reloadWeek();
      })
      .catch((err: unknown) => {
        showError(getErrorMessage(err));
        transferBtn.disabled = false;
      });
  });

  // Ouverture automatique depuis une fiche recette (?addRecipe={uuid})
  const preselected = parsePreselectedRecipe(root.dataset['preselectedRecipe']);
  if (preselected && dialog) {
    renderCandidateRecipes([preselected]);
    dialog.showModal();
  }
};
