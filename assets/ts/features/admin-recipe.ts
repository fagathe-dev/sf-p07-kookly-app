// =============================================================================
// admin-recipe.ts — Liste admin recettes & Éditeur 2 colonnes (upload, régimes live)
// =============================================================================

import { escapeHtml, slugify } from 'core-ts';
import { api, getErrorMessage } from '../api/client';
import {
  ALL_UNITS,
  DIET_LABELS,
  isPublicDietBadge,
  STATUS_LABELS,
  UNIT_LABELS,
  type MeasurementUnit,
  type RecipeCategory,
  type RecipePublishStatus,
} from '../domain/enums';
import { computeRecipeDiets } from '../domain/recipe-scaler';
import type { Ingredient, Recipe, RecipeSummary } from '../types';
import { parseIngredientsJson } from './ingredient-picker';

interface LineState {
  ingredientId: string;
  quantity: number;
  unit: MeasurementUnit;
  isScalable: boolean;
  alternatives: string;
}

interface StepState {
  instruction: string;
  durationMinutes: string;
}

interface UploadImageResponse {
  path: string;
  url: string;
}

const parseInitialRecipe = (raw: string | undefined): Recipe | null => {
  if (!raw) return null;
  try {
    const parsed: unknown = JSON.parse(raw);
    return typeof parsed === 'object' && parsed !== null ? (parsed as Recipe) : null;
  } catch {
    return null;
  }
};

export const mountAdminRecipesList = (): void => {
  const root = document.querySelector<HTMLElement>('[data-kk-admin-recipes-list]');
  if (!root) return;

  const errorEl = root.querySelector<HTMLElement>('[data-kk-admin-recipes-error]');
  const showError = (msg: string | null): void => {
    if (!errorEl) return;
    errorEl.textContent = msg ?? '';
    errorEl.hidden = msg === null;
  };

  root.addEventListener('click', (event) => {
    const target = event.target as Element | null;

    const toggleBtn = target?.closest<HTMLButtonElement>(
      '[data-kk-recipe-toggle-status]',
    );
    if (toggleBtn) {
      const id = toggleBtn.dataset['kkRecipeToggleStatus'];
      const current = toggleBtn.dataset['currentStatus'] as
        | RecipePublishStatus
        | undefined;
      if (!id || !current) return;

      const nextStatus: RecipePublishStatus =
        current === 'PUBLISHED' ? 'DRAFT' : 'PUBLISHED';
      showError(null);
      toggleBtn.disabled = true;

      void api
        .patch<RecipeSummary>(`/admin/recipes/${id}/status`, { status: nextStatus })
        .then((updated) => {
          toggleBtn.dataset['currentStatus'] = updated.status;
          toggleBtn.textContent =
            updated.status === 'PUBLISHED' ? 'Dépublier' : 'Publier';
          const badge = toggleBtn
            .closest('tr')
            ?.querySelector<HTMLElement>('[data-kk-recipe-status-badge]');
          if (badge) {
            badge.className = `badge ${updated.status === 'PUBLISHED' ? 'badge-success' : 'badge-secondary'}`;
            badge.textContent = STATUS_LABELS[updated.status];
          }
        })
        .catch((err: unknown) => {
          showError(getErrorMessage(err));
        })
        .finally(() => {
          toggleBtn.disabled = false;
        });
      return;
    }

    const delBtn = target?.closest<HTMLButtonElement>('[data-kk-recipe-delete]');
    if (delBtn) {
      const id = delBtn.dataset['kkRecipeDelete'];
      const title = delBtn.dataset['recipeTitle'] ?? 'cette recette';
      if (!id || !window.confirm(`Supprimer définitivement « ${title} » ?`)) return;

      showError(null);
      delBtn.disabled = true;
      void api
        .delete(`/admin/recipes/${id}`)
        .then(() => {
          delBtn.closest('tr')?.remove();
        })
        .catch((err: unknown) => {
          showError(getErrorMessage(err));
          delBtn.disabled = false;
        });
    }
  });
};

export const mountAdminRecipeEditor = (): void => {
  const root = document.querySelector<HTMLElement>('[data-kk-admin-recipe-editor]');
  if (!root) return;

  const recipeId = root.dataset['recipeId'] ?? '';
  const catalog = parseIngredientsJson(root.dataset['ingredients']);
  const byId = new Map<string, Ingredient>(catalog.map((i) => [i.id, i]));
  const initial = parseInitialRecipe(root.dataset['initial']);

  const form = root.querySelector<HTMLFormElement>('[data-kk-recipe-editor-form]');
  const errorEl = root.querySelector<HTMLElement>('[data-kk-recipe-editor-error]');
  const linesList = root.querySelector<HTMLUListElement>('[data-kk-lines-list]');
  const stepsList = root.querySelector<HTMLOListElement>('[data-kk-steps-list]');
  const addLineBtn = root.querySelector<HTMLButtonElement>('[data-kk-add-line]');
  const addStepBtn = root.querySelector<HTMLButtonElement>('[data-kk-add-step]');
  const dietsBox = root.querySelector<HTMLElement>('[data-kk-computed-diets]');
  const saveBtn = root.querySelector<HTMLButtonElement>('[data-kk-recipe-save]');

  const titleInput = form?.querySelector<HTMLInputElement>('input[name="title"]');
  const slugInput = form?.querySelector<HTMLInputElement>('input[name="slug"]');
  const imagePathInput = form?.querySelector<HTMLInputElement>('[data-kk-image-path]');
  const imageFileInput = form?.querySelector<HTMLInputElement>('[data-kk-image-file]');
  const imagePreview = form?.querySelector<HTMLElement>('[data-kk-image-preview]');
  const uploadLabel = form?.querySelector<HTMLElement>('[data-kk-upload-label]');

  let slugTouched = (slugInput?.value.trim() ?? '') !== '';

  const lines: LineState[] = initial
    ? initial.ingredients.map((l) => ({
        ingredientId: l.ingredientId,
        quantity: l.quantity,
        unit: l.unit,
        isScalable: l.isScalable,
        alternatives: l.alternatives ?? '',
      }))
    : [];

  const steps: StepState[] =
    initial && initial.steps.length > 0
      ? initial.steps.map((s) => ({
          instruction: s.instruction,
          durationMinutes:
            typeof s.durationMinutes === 'number' && s.durationMinutes > 0
              ? String(s.durationMinutes)
              : '',
        }))
      : [{ instruction: '', durationMinutes: '' }];

  const showError = (msg: string | null): void => {
    if (!errorEl) return;
    errorEl.textContent = msg ?? '';
    errorEl.hidden = msg === null;
  };

  const renderComputedDiets = (): void => {
    if (!dietsBox) return;
    const selectedIngredients = lines
      .map((l) => byId.get(l.ingredientId))
      .filter((ing): ing is Ingredient => ing !== undefined);

    if (selectedIngredients.length === 0) {
      dietsBox.innerHTML = '<span class="kk-muted">Ajoutez des ingrédients…</span>';
      return;
    }

    // Uniquement les badges publics (jamais HALAL ni KOSHER)
    const deduced = computeRecipeDiets(selectedIngredients).filter((d) =>
      isPublicDietBadge(d),
    );
    dietsBox.innerHTML =
      deduced.length === 0
        ? '<span class="kk-muted">Aucun régime public spécifique</span>'
        : deduced
            .map(
              (d) =>
                `<span class="badge badge-secondary">${escapeHtml(DIET_LABELS[d])}</span>`,
            )
            .join('');
  };

  const ingredientOptionsHtml = (selectedId: string): string =>
    catalog
      .map(
        (ing) =>
          `<option value="${escapeHtml(ing.id)}"${ing.id === selectedId ? ' selected' : ''}>${escapeHtml(ing.name)}</option>`,
      )
      .join('');

  const unitOptionsHtml = (selectedUnit: MeasurementUnit): string =>
    ALL_UNITS.map(
      (u) =>
        `<option value="${u}"${u === selectedUnit ? ' selected' : ''}>${escapeHtml(UNIT_LABELS[u])}</option>`,
    ).join('');

  const renderLines = (): void => {
    if (!linesList) return;
    linesList.innerHTML = lines
      .map(
        (line, idx) => `<li class="kk-line" data-line-idx="${idx}">
          <span class="kk-muted">#${idx + 1}</span>
          <select class="form-select form-select-sm" data-line-field="ingredientId" aria-label="Ingrédient ligne ${idx + 1}">
            ${ingredientOptionsHtml(line.ingredientId)}
          </select>
          <input
            type="number"
            step="0.1"
            min="0.1"
            class="form-control form-control-sm"
            value="${line.quantity}"
            data-line-field="quantity"
            aria-label="Quantité ligne ${idx + 1}"
          >
          <select class="form-select form-select-sm" data-line-field="unit" aria-label="Unité ligne ${idx + 1}">
            ${unitOptionsHtml(line.unit)}
          </select>
          <label class="form-check">
            <input type="checkbox" class="form-check-input" data-line-field="isScalable"${line.isScalable ? ' checked' : ''}>
            <span class="form-check-label">Scalable</span>
          </label>
          <button type="button" class="btn btn-ghost btn-sm" data-line-remove="${idx}" aria-label="Supprimer la ligne ${idx + 1}">✕</button>
          <input
            type="text"
            class="form-control form-control-sm kk-line-alt"
            placeholder="Alternative facultative (ex. colza ou tournesol)"
            maxlength="180"
            value="${escapeHtml(line.alternatives)}"
            data-line-field="alternatives"
          >
        </li>`,
      )
      .join('');
    renderComputedDiets();
  };

  const renderSteps = (): void => {
    if (!stepsList) return;
    stepsList.innerHTML = steps
      .map(
        (step, idx) => `<li data-step-idx="${idx}">
          <span class="kk-step-number">${idx + 1}</span>
          <textarea
            rows="2"
            class="form-control"
            placeholder="Décrivez l'étape ${idx + 1}…"
            data-step-field="instruction"
            required
          >${escapeHtml(step.instruction)}</textarea>
          <div class="kk-step-tools">
            <label class="kk-inline-field">
              <span>⏱ Min :</span>
              <input
                type="number"
                min="1"
                max="1440"
                class="form-control form-control-sm"
                value="${escapeHtml(step.durationMinutes)}"
                placeholder="—"
                data-step-field="durationMinutes"
              >
            </label>
            <button type="button" class="btn btn-ghost btn-sm" data-step-up="${idx}" ${idx === 0 ? 'disabled' : ''} aria-label="Monter l'étape">↑</button>
            <button type="button" class="btn btn-ghost btn-sm" data-step-down="${idx}" ${idx >= steps.length - 1 ? 'disabled' : ''} aria-label="Descendre l'étape">↓</button>
            <button type="button" class="btn btn-ghost btn-sm" data-step-remove="${idx}" aria-label="Supprimer l'étape">✕</button>
          </div>
        </li>`,
      )
      .join('');
  };

  linesList?.addEventListener('change', (event) => {
    const el = event.target as HTMLElement | null;
    const row = el?.closest<HTMLElement>('[data-line-idx]');
    if (!el || !row) return;
    const idx = Number(row.dataset['lineIdx']);
    const line = lines[idx];
    if (!line) return;

    const field = el.dataset['lineField'];
    if (field === 'ingredientId' && el instanceof HTMLSelectElement) {
      line.ingredientId = el.value;
      renderComputedDiets();
    } else if (field === 'quantity' && el instanceof HTMLInputElement) {
      line.quantity = Math.max(0.1, Number(el.value || '1'));
    } else if (field === 'unit' && el instanceof HTMLSelectElement) {
      line.unit = el.value as MeasurementUnit;
    } else if (field === 'isScalable' && el instanceof HTMLInputElement) {
      line.isScalable = el.checked;
    } else if (field === 'alternatives' && el instanceof HTMLInputElement) {
      line.alternatives = el.value;
    }
  });

  linesList?.addEventListener('input', (event) => {
    const el = event.target as HTMLElement | null;
    const row = el?.closest<HTMLElement>('[data-line-idx]');
    if (!el || !row) return;
    const line = lines[Number(row.dataset['lineIdx'])];
    if (!line) return;
    if (el.dataset['lineField'] === 'alternatives' && el instanceof HTMLInputElement) {
      line.alternatives = el.value;
    } else if (
      el.dataset['lineField'] === 'quantity' &&
      el instanceof HTMLInputElement
    ) {
      line.quantity = Math.max(0.1, Number(el.value || '1'));
    }
  });

  linesList?.addEventListener('click', (event) => {
    const removeBtn = (event.target as Element | null)?.closest<HTMLButtonElement>(
      '[data-line-remove]',
    );
    if (!removeBtn) return;
    const idx = Number(removeBtn.dataset['lineRemove']);
    lines.splice(idx, 1);
    renderLines();
  });

  addLineBtn?.addEventListener('click', () => {
    const first = catalog[0];
    if (!first) return;
    lines.push({
      ingredientId: first.id,
      quantity: 100,
      unit: 'G',
      isScalable: true,
      alternatives: '',
    });
    renderLines();
  });

  stepsList?.addEventListener('input', (event) => {
    const el = event.target as HTMLElement | null;
    const row = el?.closest<HTMLElement>('[data-step-idx]');
    if (!el || !row) return;
    const step = steps[Number(row.dataset['stepIdx'])];
    if (!step) return;
    if (
      el.dataset['stepField'] === 'instruction' &&
      el instanceof HTMLTextAreaElement
    ) {
      step.instruction = el.value;
    } else if (
      el.dataset['stepField'] === 'durationMinutes' &&
      el instanceof HTMLInputElement
    ) {
      step.durationMinutes = el.value;
    }
  });

  stepsList?.addEventListener('click', (event) => {
    const target = event.target as Element | null;
    const upBtn = target?.closest<HTMLButtonElement>('[data-step-up]');
    if (upBtn) {
      const idx = Number(upBtn.dataset['stepUp']);
      const current = steps[idx];
      const prev = steps[idx - 1];
      if (idx > 0 && current && prev) {
        steps[idx - 1] = current;
        steps[idx] = prev;
        renderSteps();
      }
      return;
    }

    const downBtn = target?.closest<HTMLButtonElement>('[data-step-down]');
    if (downBtn) {
      const idx = Number(downBtn.dataset['stepDown']);
      const current = steps[idx];
      const next = steps[idx + 1];
      if (idx < steps.length - 1 && current && next) {
        steps[idx + 1] = current;
        steps[idx] = next;
        renderSteps();
      }
      return;
    }

    const removeBtn = target?.closest<HTMLButtonElement>('[data-step-remove]');
    if (removeBtn) {
      const idx = Number(removeBtn.dataset['stepRemove']);
      steps.splice(idx, 1);
      renderSteps();
    }
  });

  addStepBtn?.addEventListener('click', () => {
    steps.push({ instruction: '', durationMinutes: '' });
    renderSteps();
  });

  titleInput?.addEventListener('input', () => {
    if (!slugTouched && slugInput) {
      slugInput.value = slugify(titleInput.value);
    }
  });
  slugInput?.addEventListener('input', () => {
    slugTouched = slugInput.value.trim() !== '';
  });

  imageFileInput?.addEventListener('change', () => {
    const file = imageFileInput.files?.[0];
    if (!file) return;

    showError(null);
    if (uploadLabel) uploadLabel.textContent = 'Envoi en cours…';
    imageFileInput.disabled = true;

    const formData = new FormData();
    formData.append('file', file);

    void api
      .post<UploadImageResponse>('/admin/media/recipe-image', formData)
      .then((uploaded) => {
        if (imagePathInput) imagePathInput.value = uploaded.path;
        if (imagePreview) {
          imagePreview.innerHTML = `<img src="${escapeHtml(uploaded.url)}" alt="Aperçu">`;
        }
      })
      .catch((err: unknown) => {
        showError(getErrorMessage(err));
      })
      .finally(() => {
        if (uploadLabel) uploadLabel.textContent = 'Téléverser un fichier image';
        imageFileInput.disabled = false;
        imageFileInput.value = '';
      });
  });

  form?.addEventListener('submit', (event) => {
    event.preventDefault();
    showError(null);
    if (saveBtn) saveBtn.disabled = true;

    const getVal = (name: string): string =>
      form.querySelector<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>(
        `[name="${name}"]`,
      )?.value ?? '';

    const payload = {
      title: getVal('title').trim(),
      slug: getVal('slug').trim() || null,
      description: getVal('description').trim(),
      category: (getVal('category') || 'MAIN') as RecipeCategory,
      status: (getVal('status') || 'DRAFT') as RecipePublishStatus,
      difficulty: Math.max(1, Math.min(5, Number(getVal('difficulty') || '1'))),
      prepTimeMinutes: Math.max(0, Number(getVal('prepTimeMinutes') || '0')),
      cookTimeMinutes: Math.max(0, Number(getVal('cookTimeMinutes') || '0')),
      baseServings: Math.max(1, Number(getVal('baseServings') || '2')),
      kcalPerServing: Math.max(0, Number(getVal('kcalPerServing') || '0')),
      isWeightLoss: Boolean(
        form.querySelector<HTMLInputElement>('input[name="isWeightLoss"]')?.checked,
      ),
      imageUrl: getVal('imageUrl').trim(),
      ingredients: lines.map((l) => ({
        ingredientId: l.ingredientId,
        quantity: l.quantity,
        unit: l.unit,
        isScalable: l.isScalable,
        alternatives: l.alternatives.trim() || null,
      })),
      steps: steps
        .filter((s) => s.instruction.trim() !== '')
        .map((s, idx) => ({
          order: idx + 1,
          instruction: s.instruction.trim(),
          durationMinutes:
            s.durationMinutes.trim() !== '' && Number(s.durationMinutes) > 0
              ? Number(s.durationMinutes)
              : null,
        })),
    };

    const request =
      recipeId !== ''
        ? api.put<Recipe>(`/admin/recipes/${recipeId}`, payload)
        : api.post<Recipe>('/admin/recipes', payload);

    void request
      .then((saved) => {
        window.location.assign(`/admin/recettes/${saved.id}/modifier`);
      })
      .catch((err: unknown) => {
        showError(getErrorMessage(err));
        if (saveBtn) saveBtn.disabled = false;
      });
  });

  renderLines();
  renderSteps();
};
