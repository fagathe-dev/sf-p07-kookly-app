// =============================================================================
// ingredient-picker.ts — Sélecteur d'ingrédients (chips + auto-complétion)
// -----------------------------------------------------------------------------
// Utilisé pour Mon Frigo & Placards, l'Onboarding et les Préférences (ingrédients bannis).
// =============================================================================

import {
  loadIngredientIcons,
  renderIngredientIconElement,
  type IngredientIconMap,
} from '../domain/ingredient-icon';
import type { Ingredient } from '../types';

export interface IngredientPickerController {
  getIds: () => string[];
  setIds: (ids: string[]) => void;
}

export const parseIngredientsJson = (raw: string | undefined): Ingredient[] => {
  if (!raw) return [];
  try {
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) ? (parsed as Ingredient[]) : [];
  } catch {
    return [];
  }
};

export const mountIngredientPicker = (
  container: HTMLElement,
  catalog: readonly Ingredient[],
  onChange?: (ids: string[]) => void,
): IngredientPickerController => {
  const chipsBox = container.querySelector<HTMLElement>('[data-kk-picker-chips]');
  const input = container.querySelector<HTMLInputElement>('[data-kk-picker-input]');
  const suggestionsEl = container.querySelector<HTMLUListElement>(
    '[data-kk-picker-suggestions]',
  );
  const inputName = container.dataset['inputName'] ?? '';
  const isDanger = container.dataset['chipRole'] === 'danger';

  const byId = new Map<string, Ingredient>(catalog.map((item) => [item.id, item]));
  const selectedIds = new Set<string>();
  container.querySelectorAll<HTMLElement>('[data-kk-chip-id]').forEach((chip) => {
    const id = chip.dataset['kkChipId'];
    if (id) selectedIds.add(id);
  });

  let iconMap: IngredientIconMap = {};
  void loadIngredientIcons().then((loaded) => {
    iconMap = loaded;
  });

  const renderChip = (ingredient: Ingredient): HTMLSpanElement => {
    const chip = document.createElement('span');
    chip.className = isDanger ? 'chip kk-picker-chip-danger' : 'chip';
    chip.dataset['kkChipId'] = ingredient.id;

    chip.appendChild(renderIngredientIconElement(ingredient.slug, '', iconMap, 'sm'));

    const label = document.createElement('span');
    label.textContent = ingredient.name;
    chip.appendChild(label);

    if (inputName !== '') {
      const hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = inputName;
      hidden.value = ingredient.id;
      chip.appendChild(hidden);
    }

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'kk-chip-remove';
    removeBtn.dataset['kkChipRemove'] = '';
    removeBtn.setAttribute('aria-label', `Retirer ${ingredient.name}`);
    removeBtn.textContent = '✕';
    chip.appendChild(removeBtn);

    return chip;
  };

  const syncDomChips = (): void => {
    if (!chipsBox || !input) return;
    chipsBox.querySelectorAll('[data-kk-chip-id]').forEach((el) => {
      el.remove();
    });
    for (const id of selectedIds) {
      const ingredient = byId.get(id);
      if (ingredient) {
        chipsBox.insertBefore(renderChip(ingredient), input);
      }
    }
  };

  const hideSuggestions = (): void => {
    if (suggestionsEl) {
      suggestionsEl.hidden = true;
      suggestionsEl.innerHTML = '';
    }
  };

  const emit = (): void => {
    onChange?.([...selectedIds]);
  };

  const addIngredient = (ingredient: Ingredient): void => {
    if (selectedIds.has(ingredient.id)) return;
    selectedIds.add(ingredient.id);
    if (chipsBox && input) {
      chipsBox.insertBefore(renderChip(ingredient), input);
      input.value = '';
    }
    hideSuggestions();
    emit();
  };

  const removeIngredient = (id: string): void => {
    if (!selectedIds.delete(id)) return;
    chipsBox?.querySelector(`[data-kk-chip-id="${CSS.escape(id)}"]`)?.remove();
    emit();
  };

  const updateSuggestions = (): void => {
    if (!input || !suggestionsEl) return;
    const query = input.value.trim().toLowerCase();
    if (query === '') {
      hideSuggestions();
      return;
    }

    const matches = catalog
      .filter(
        (item) =>
          !selectedIds.has(item.id) &&
          (item.name.toLowerCase().includes(query) || item.slug.includes(query)),
      )
      .slice(0, 8);

    suggestionsEl.innerHTML = '';
    if (matches.length === 0) {
      suggestionsEl.hidden = true;
      return;
    }

    for (const item of matches) {
      const li = document.createElement('li');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.appendChild(renderIngredientIconElement(item.slug, '', iconMap, 'sm'));
      const text = document.createElement('span');
      text.textContent = item.name;
      btn.appendChild(text);
      btn.addEventListener('click', () => {
        addIngredient(item);
      });
      li.appendChild(btn);
      suggestionsEl.appendChild(li);
    }
    suggestionsEl.hidden = false;
  };

  input?.addEventListener('input', updateSuggestions);
  input?.addEventListener('focus', updateSuggestions);
  input?.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      hideSuggestions();
    } else if (
      event.key === 'Backspace' &&
      input.value === '' &&
      selectedIds.size > 0
    ) {
      const all = [...selectedIds];
      const last = all[all.length - 1];
      if (last) removeIngredient(last);
    }
  });

  chipsBox?.addEventListener('click', (event) => {
    const removeBtn = (event.target as Element | null)?.closest<HTMLElement>(
      '[data-kk-chip-remove]',
    );
    if (!removeBtn) return;
    const chip = removeBtn.closest<HTMLElement>('[data-kk-chip-id]');
    const id = chip?.dataset['kkChipId'];
    if (id) removeIngredient(id);
  });

  document.addEventListener('click', (event) => {
    if (!container.contains(event.target as Node | null)) {
      hideSuggestions();
    }
  });

  return {
    getIds: () => [...selectedIds],
    setIds: (ids: string[]) => {
      selectedIds.clear();
      for (const id of ids) {
        if (byId.has(id)) selectedIds.add(id);
      }
      syncDomChips();
    },
  };
};
