// =============================================================================
// admin-ingredients.ts — CRUD référentiel d'ingrédients, dietaryFlags & aperçu SVG/emoji
// =============================================================================

import { slugify } from 'core-ts';
import { api, getErrorMessage } from '../api/client';
import type { IngredientAisle, IngredientFlag, PublicDietTag } from '../domain/enums';
import {
  loadIngredientIcons,
  renderIngredientIconElement,
  type IngredientIconMap,
} from '../domain/ingredient-icon';
import type { Ingredient } from '../types';

const parseItemsMap = (raw: string | undefined): Record<string, Ingredient> => {
  if (!raw) return {};
  try {
    const parsed: unknown = JSON.parse(raw);
    return typeof parsed === 'object' && parsed !== null
      ? (parsed as Record<string, Ingredient>)
      : {};
  } catch {
    return {};
  }
};

export const mountAdminIngredients = (): void => {
  const root = document.querySelector<HTMLElement>('[data-kk-admin-ingredients]');
  if (!root) return;

  const itemsMap = parseItemsMap(root.dataset['items']);
  const pageErrorEl = root.querySelector<HTMLElement>('[data-kk-ing-page-error]');
  const newBtn = root.querySelector<HTMLButtonElement>('[data-kk-ing-new]');
  const dialog = root.querySelector<HTMLDialogElement>('[data-kk-ing-dialog]');
  const dialogTitle = root.querySelector<HTMLElement>('[data-kk-ing-dialog-title]');
  const form = root.querySelector<HTMLFormElement>('[data-kk-ing-form]');
  const formErrorEl = root.querySelector<HTMLElement>('[data-kk-ing-form-error]');
  const previewEl = root.querySelector<HTMLElement>('[data-kk-ing-icon-preview]');
  const submitBtn = root.querySelector<HTMLButtonElement>('[data-kk-ing-submit]');

  let iconMap: IngredientIconMap = {};
  let slugTouched = false;

  void loadIngredientIcons().then((loaded) => {
    iconMap = loaded;
  });

  const idInput = form?.querySelector<HTMLInputElement>('input[name="id"]');
  const nameInput = form?.querySelector<HTMLInputElement>('input[name="name"]');
  const slugInput = form?.querySelector<HTMLInputElement>('input[name="slug"]');
  const aisleSelect = form?.querySelector<HTMLSelectElement>('select[name="aisle"]');
  const stapleInput = form?.querySelector<HTMLInputElement>(
    'input[name="isPantryStaple"]',
  );
  const iconInput = form?.querySelector<HTMLTextAreaElement>('textarea[name="icon"]');

  const renderPreview = (): void => {
    if (!previewEl) return;
    const slug = slugInput?.value.trim() ?? '';
    const name = nameInput?.value.trim() || 'Aperçu';
    const rawIcon = iconInput?.value.trim() ?? '';
    const override = rawIcon !== '' ? rawIcon : null;

    previewEl.innerHTML = '';
    previewEl.appendChild(renderIngredientIconElement(slug, name, iconMap, 'lg', override));
    previewEl.appendChild(renderIngredientIconElement(slug, name, iconMap, 'sm', override));
  };

  const openForNew = (): void => {
    if (!form) return;
    form.reset();
    if (idInput) idInput.value = '';
    if (dialogTitle) dialogTitle.textContent = 'Nouvel ingrédient';
    if (formErrorEl) formErrorEl.hidden = true;
    form
      .querySelectorAll<HTMLInputElement>('input[name="compatibleDiets[]"]')
      .forEach((cb) => {
        cb.checked = true;
      });
    form
      .querySelectorAll<HTMLInputElement>('input[name="dietaryFlags[]"]')
      .forEach((cb) => {
        cb.checked = false;
      });
    slugTouched = false;
    renderPreview();
    dialog?.showModal();
  };

  const openForEdit = (ingredient: Ingredient): void => {
    if (!form) return;
    if (idInput) idInput.value = ingredient.id;
    if (nameInput) nameInput.value = ingredient.name;
    if (slugInput) slugInput.value = ingredient.slug;
    if (aisleSelect) aisleSelect.value = ingredient.aisle;
    if (stapleInput) stapleInput.checked = ingredient.isPantryStaple;
    if (iconInput) iconInput.value = ingredient.icon ?? '';

    form
      .querySelectorAll<HTMLInputElement>('input[name="compatibleDiets[]"]')
      .forEach((cb) => {
        cb.checked = ingredient.compatibleDiets.includes(cb.value as PublicDietTag);
      });
    form
      .querySelectorAll<HTMLInputElement>('input[name="dietaryFlags[]"]')
      .forEach((cb) => {
        cb.checked = ingredient.dietaryFlags.includes(cb.value as IngredientFlag);
      });

    if (dialogTitle) dialogTitle.textContent = `Modifier « ${ingredient.name} »`;
    if (formErrorEl) formErrorEl.hidden = true;
    slugTouched = true;
    renderPreview();
    dialog?.showModal();
  };

  newBtn?.addEventListener('click', openForNew);

  dialog?.querySelectorAll<HTMLElement>('[data-kk-dialog-close]').forEach((btn) => {
    btn.addEventListener('click', () => {
      dialog.close();
    });
  });

  nameInput?.addEventListener('input', () => {
    if (!slugTouched && slugInput) {
      slugInput.value = slugify(nameInput.value);
    }
    renderPreview();
  });
  slugInput?.addEventListener('input', () => {
    slugTouched = slugInput.value.trim() !== '';
    renderPreview();
  });
  iconInput?.addEventListener('input', renderPreview);

  root.addEventListener('click', (event) => {
    const target = event.target as Element | null;
    const editBtn = target?.closest<HTMLButtonElement>('[data-kk-ing-edit]');
    if (editBtn) {
      const id = editBtn.dataset['kkIngEdit'];
      const ing = id ? itemsMap[id] : undefined;
      if (ing) openForEdit(ing);
      return;
    }

    const delBtn = target?.closest<HTMLButtonElement>('[data-kk-ing-delete]');
    if (delBtn) {
      const id = delBtn.dataset['kkIngDelete'];
      const name = delBtn.dataset['ingName'] ?? 'cet ingrédient';
      if (!id || !window.confirm(`Supprimer définitivement « ${name} » ?`)) return;

      if (pageErrorEl) pageErrorEl.hidden = true;
      delBtn.disabled = true;
      void api
        .delete(`/admin/ingredients/${id}`)
        .then(() => loadIngredientIcons(true))
        .then(() => {
          delBtn.closest('tr')?.remove();
        })
        .catch((err: unknown) => {
          if (pageErrorEl) {
            pageErrorEl.textContent = getErrorMessage(err);
            pageErrorEl.hidden = false;
          }
          delBtn.disabled = false;
        });
    }
  });

  form?.addEventListener('submit', (event) => {
    event.preventDefault();
    if (formErrorEl) formErrorEl.hidden = true;
    if (submitBtn) submitBtn.disabled = true;

    const id = idInput?.value.trim() ?? '';
    const compatibleDiets = [
      ...form.querySelectorAll<HTMLInputElement>(
        'input[name="compatibleDiets[]"]:checked',
      ),
    ].map((cb) => cb.value as PublicDietTag);
    const dietaryFlags = [
      ...form.querySelectorAll<HTMLInputElement>('input[name="dietaryFlags[]"]:checked'),
    ].map((cb) => cb.value as IngredientFlag);

    const payload = {
      name: nameInput?.value.trim() ?? '',
      slug: slugInput?.value.trim() || null,
      aisle: (aisleSelect?.value ?? 'PRODUCE') as IngredientAisle,
      isPantryStaple: Boolean(stapleInput?.checked),
      compatibleDiets,
      dietaryFlags,
      icon: iconInput?.value.trim() || null,
    };

    const request =
      id !== ''
        ? api.put<Ingredient>(`/admin/ingredients/${id}`, payload)
        : api.post<Ingredient>('/admin/ingredients', payload);

    void request
      .then(() => loadIngredientIcons(true))
      .then(() => {
        dialog?.close();
        window.location.reload();
      })
      .catch((err: unknown) => {
        if (formErrorEl) {
          formErrorEl.textContent = getErrorMessage(err);
          formErrorEl.hidden = false;
        }
        if (submitBtn) submitBtn.disabled = false;
      });
  });
};
