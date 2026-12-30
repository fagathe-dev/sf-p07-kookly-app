// =============================================================================
// fridge.ts — Mon Frigo & Placards, filtres de session, Mode Invités et Shuffle
// =============================================================================

import { escapeHtml } from 'core-ts';
import { api, getErrorMessage } from '../api/client';
import {
  CATEGORY_SINGULAR_LABELS,
  DIET_LABELS,
  isPublicDietBadge,
  NOTEBOOK_STATUS_LABELS,
  type DietTag,
} from '../domain/enums';
import {
  differsFromProfile,
  effectiveDiets,
  filtersFromProfile,
  setGuestMode,
  toggleDiet,
} from '../domain/session-filters';
import type { RecipeSummary } from '../types';

interface MatchedRecipeItem extends RecipeSummary {
  url: string;
  match: {
    isReady: boolean;
    label: string;
    missing: { ingredientId: string; slug: string; name: string }[];
  };
}

interface MatchApiResponse {
  items: MatchedRecipeItem[];
  total: number;
  pantryCount: number;
}

interface ShuffleApiResponse {
  id: string;
  url: string;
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

const renderMatchedCard = (recipe: MatchedRecipeItem): string => {
  const totalMinutes = recipe.prepTimeMinutes + recipe.cookTimeMinutes;
  const missingNames = recipe.match.missing.map((m) => m.name);
  const missingPreview =
    missingNames.length > 0
      ? `<p class="kk-missing">Il manque : ${escapeHtml(missingNames.slice(0, 3).join(', '))}${missingNames.length > 3 ? '…' : ''}</p>`
      : '';

  // Règle absolue : seuls les badges publics s'affichent sur une carte recette (jamais HALAL/KOSHER)
  const badgesHtml = [
    recipe.isWeightLoss ? '<span class="badge badge-info">Léger</span>' : '',
    ...recipe.diets
      .filter((d) => isPublicDietBadge(d))
      .map((d) => `<span class="badge badge-secondary">${escapeHtml(DIET_LABELS[d])}</span>`),
  ].join('');

  const mediaInner = recipe.imageUrl
    ? `<img src="${escapeHtml(recipe.imageUrl)}" alt="${escapeHtml(recipe.title)}" loading="lazy">`
    : '<span class="kk-recipe-image-fallback" aria-hidden="true">🍲</span>';

  const notebookHtml = recipe.notebook
    ? `<div class="kk-recipe-card-footer">
        <span class="badge ${recipe.notebook.status === 'COOKED' ? 'badge-success' : 'badge-primary'}">
          ${escapeHtml(NOTEBOOK_STATUS_LABELS[recipe.notebook.status])}
        </span>
        ${recipe.notebook.rating ? `<span class="kk-rating-small">★ ${recipe.notebook.rating}/5</span>` : ''}
      </div>`
    : '';

  return `<article class="card kk-recipe-card" data-recipe-id="${escapeHtml(recipe.id)}">
    <a href="${escapeHtml(recipe.url)}" class="kk-recipe-card-media">
      <div class="kk-recipe-image kk-recipe-image-${escapeHtml(recipe.category.toLowerCase())}">
        ${mediaInner}
      </div>
      <span class="badge ${recipe.match.isReady ? 'badge-success' : 'badge-primary'} kk-match">
        ${escapeHtml(recipe.match.label)}
      </span>
      <span class="kk-time-pill">⏱ ${totalMinutes} min</span>
    </a>
    <div class="card-body kk-recipe-card-body">
      <span class="kk-recipe-card-cat">${escapeHtml(CATEGORY_SINGULAR_LABELS[recipe.category])}</span>
      <h3 class="kk-recipe-card-title">
        <a href="${escapeHtml(recipe.url)}">${escapeHtml(recipe.title)}</a>
      </h3>
      <div class="kk-recipe-card-meta">
        <span>🔥 ${recipe.kcalPerServing} kcal/part</span>
        <span>👨‍🍳 Diff. ${recipe.difficulty}/5</span>
      </div>
      ${missingPreview}
      <div class="kk-badges">${badgesHtml}</div>
      ${notebookHtml}
    </div>
  </article>`;
};

export const mountFridge = (): void => {
  const root = document.querySelector<HTMLElement>('[data-kk-fridge-root]');
  if (!root) return;

  const defaultDiets = parseStringArray(root.dataset['defaultDiets']) as DietTag[];
  const defaultServings = Math.max(1, Number(root.dataset['defaultServings'] ?? '2'));

  const profile = { defaultDiets, defaultServings };
  let sessionFilters = filtersFromProfile(profile);

  const pantryForm = root.querySelector<HTMLFormElement>('[data-kk-pantry-form]');
  const pantrySelect = root.querySelector<HTMLSelectElement>('[data-kk-pantry-select]');
  const pantryCountEl = root.querySelector<HTMLElement>('[data-kk-pantry-count]');
  const clearBtn = root.querySelector<HTMLButtonElement>('[data-kk-pantry-clear]');
  const guestToggle = root.querySelector<HTMLInputElement>('[data-kk-guest-toggle]');
  const banner = root.querySelector<HTMLElement>('[data-kk-session-banner]');
  const bannerText = root.querySelector<HTMLElement>('[data-kk-session-banner-text]');
  const resetBtn = root.querySelector<HTMLButtonElement>('[data-kk-session-reset]');
  const searchInput = root.querySelector<HTMLInputElement>('[data-kk-fridge-q]');
  const categorySelect = root.querySelector<HTMLSelectElement>('[data-kk-fridge-category]');
  const lightCheckbox = root.querySelector<HTMLInputElement>('[data-kk-fridge-light]');
  const dietCheckboxes = [
    ...root.querySelectorAll<HTMLInputElement>('[data-kk-fridge-diet]'),
  ];
  const countEl = root.querySelector<HTMLElement>('[data-kk-fridge-count]');
  const resultsEl = root.querySelector<HTMLElement>('[data-kk-fridge-results]');
  const errorEl = root.querySelector<HTMLElement>('[data-kk-fridge-error]');
  const shuffleBtn = root.querySelector<HTMLButtonElement>('[data-kk-shuffle-btn]');
  const shuffleMode = root.querySelector<HTMLSelectElement>('[data-kk-shuffle-mode]');

  let lastShuffleId: string | undefined;
  let searchDebounce: number | null = null;

  const showError = (message: string | null): void => {
    if (!errorEl) return;
    errorEl.textContent = message ?? '';
    errorEl.hidden = message === null;
  };

  const syncFilterControls = (): void => {
    const active = effectiveDiets(sessionFilters);
    dietCheckboxes.forEach((cb) => {
      cb.disabled = sessionFilters.guestMode;
      cb.checked = active.includes(cb.value as DietTag);
    });
    if (guestToggle) guestToggle.checked = sessionFilters.guestMode;

    const changed = differsFromProfile(sessionFilters, profile);
    if (banner) banner.hidden = !changed;
    if (bannerText && changed) {
      bannerText.textContent = sessionFilters.guestMode
        ? 'Mode Invités actif (4 parts) : vos régimes habituels sont suspendus pour cette session, vos ingrédients bannis restent exclus.'
        : 'Filtres modifiés pour cette session uniquement (vos préférences enregistrées ne changent pas).';
    }
  };

  const refreshMatches = async (): Promise<void> => {
    showError(null);
    try {
      const response = await api.get<MatchApiResponse>('/recipes/match', {
        diets: effectiveDiets(sessionFilters),
        category: categorySelect?.value ?? '',
        q: searchInput?.value.trim() ?? '',
        weightLoss: lightCheckbox?.checked ? true : undefined,
      });

      if (countEl) {
        countEl.textContent = `${response.total} recette${response.total > 1 ? 's' : ''} compatible${response.total > 1 ? 's' : ''}`;
      }
      if (resultsEl) {
        resultsEl.innerHTML =
          response.items.length === 0
            ? `<div class="card kk-empty" style="grid-column: 1 / -1;">
                <p class="kk-empty-title">Aucune recette compatible avec ces filtres.</p>
                <p class="kk-muted">Essayez le Mode Invités ou élargissez vos critères.</p>
              </div>`
            : response.items.slice(0, 36).map(renderMatchedCard).join('');
      }
    } catch (err: unknown) {
      showError(getErrorMessage(err));
    }
  };

  const readSelectedIngredientIds = (): string[] =>
    pantrySelect
      ? Array.from(pantrySelect.selectedOptions)
          .map((opt) => opt.value)
          .filter((val) => val !== '')
      : [];

  const syncPantryToApi = (ingredientIds: string[]): void => {
    if (pantryCountEl) pantryCountEl.textContent = String(ingredientIds.length);
    if (clearBtn) clearBtn.hidden = ingredientIds.length === 0;
    void api
      .put('/me/pantry', { ingredientIds })
      .then(() => refreshMatches())
      .catch((err: unknown) => {
        showError(getErrorMessage(err));
      });
  };

  pantrySelect?.addEventListener('change', () => {
    syncPantryToApi(readSelectedIngredientIds());
  });

  clearBtn?.addEventListener('click', () => {
    if (pantrySelect) {
      Array.from(pantrySelect.options).forEach((opt) => {
        opt.defaultSelected = false;
        opt.selected = false;
      });
    }
    pantryForm?.reset();
    syncPantryToApi([]);
  });

  guestToggle?.addEventListener('change', () => {
    sessionFilters = setGuestMode(sessionFilters, guestToggle.checked, defaultServings);
    syncFilterControls();
    void refreshMatches();
  });

  resetBtn?.addEventListener('click', () => {
    sessionFilters = filtersFromProfile(profile);
    syncFilterControls();
    void refreshMatches();
  });

  dietCheckboxes.forEach((cb) => {
    cb.addEventListener('change', () => {
      sessionFilters = toggleDiet(sessionFilters, cb.value as DietTag);
      syncFilterControls();
      void refreshMatches();
    });
  });

  categorySelect?.addEventListener('change', () => {
    void refreshMatches();
  });
  lightCheckbox?.addEventListener('change', () => {
    void refreshMatches();
  });
  searchInput?.addEventListener('input', () => {
    if (searchDebounce !== null) window.clearTimeout(searchDebounce);
    searchDebounce = window.setTimeout(() => {
      void refreshMatches();
    }, 250);
  });

  shuffleBtn?.addEventListener('click', () => {
    showError(null);
    shuffleBtn.disabled = true;
    void api
      .get<ShuffleApiResponse>('/recipes/shuffle', {
        mode: shuffleMode?.value ?? 'ALL',
        diets: effectiveDiets(sessionFilters),
        category: categorySelect?.value ?? '',
        excludeId: lastShuffleId,
      })
      .then((chosen) => {
        lastShuffleId = chosen.id;
        window.location.assign(chosen.url);
      })
      .catch((err: unknown) => {
        showError(getErrorMessage(err));
        shuffleBtn.disabled = false;
      });
  });
};
