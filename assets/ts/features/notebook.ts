// =============================================================================
// notebook.ts — Carnet personnel (« À tester », « Déjà fait », notes, pastilles)
//               + gestionnaire de pastilles & demande de code suppression compte
// =============================================================================

import { api, getErrorMessage } from '../api/client';
import { NOTEBOOK_STATUS_LABELS } from '../domain/enums';
import type { NotebookEntry, UserTag } from '../types';

interface NotebookResponse {
  notebook: NotebookEntry | null;
}

const syncRecipeNotebookUi = (entry: NotebookEntry | null): void => {
  const bookmarkBtn = document.querySelector<HTMLButtonElement>(
    '[data-kk-bookmark-toggle]',
  );
  if (bookmarkBtn) {
    const isBookmarked = entry?.status === 'BOOKMARKED';
    bookmarkBtn.dataset['bookmarked'] = isBookmarked ? '1' : '0';
    bookmarkBtn.setAttribute('aria-pressed', String(isBookmarked));
    bookmarkBtn.classList.toggle('btn-secondary', isBookmarked);
    bookmarkBtn.classList.toggle('btn-outline-primary', !isBookmarked);
    bookmarkBtn.textContent = isBookmarked ? '★ Dans À tester' : '☆ À tester';
  }

  const cookBtn = document.querySelector<HTMLButtonElement>('[data-kk-cook-open]');
  if (cookBtn) {
    cookBtn.textContent =
      entry && entry.cookedCount > 0
        ? `✓ Cuisinée (${entry.cookedCount}×)`
        : 'Marquer cuisinée';
  }

  const statusBadge = document.querySelector<HTMLElement>('[data-kk-notebook-status]');
  if (statusBadge) {
    if (!entry) {
      statusBadge.className = 'badge badge-secondary';
      statusBadge.textContent = 'Non enregistrée';
    } else {
      statusBadge.className = `badge ${entry.status === 'COOKED' ? 'badge-success' : 'badge-primary'}`;
      statusBadge.textContent = NOTEBOOK_STATUS_LABELS[entry.status];
    }
  }

  const noteEl = document.querySelector<HTMLElement>('[data-kk-notebook-note]');
  if (noteEl) {
    if (entry?.personalNote) {
      noteEl.textContent = entry.personalNote;
      noteEl.hidden = false;
    } else {
      noteEl.textContent = '';
      noteEl.hidden = true;
    }
  }

  const ratingEl = document.querySelector<HTMLElement>('[data-kk-notebook-rating]');
  if (ratingEl) {
    if (entry?.rating) {
      ratingEl.textContent = `Note personnelle : ${entry.rating}/5 ★`;
      ratingEl.hidden = false;
    } else {
      ratingEl.textContent = '';
      ratingEl.hidden = true;
    }
  }
};

const mountRecipeShowNotebook = (): void => {
  const bookmarkBtn = document.querySelector<HTMLButtonElement>(
    '[data-kk-bookmark-toggle]',
  );
  bookmarkBtn?.addEventListener('click', () => {
    const recipeId = bookmarkBtn.dataset['recipeId'];
    if (!recipeId) return;
    bookmarkBtn.disabled = true;
    void api
      .post<NotebookResponse>(`/recipes/${recipeId}/bookmark`)
      .then((res) => {
        syncRecipeNotebookUi(res.notebook);
      })
      .finally(() => {
        bookmarkBtn.disabled = false;
      });
  });

  const cookDialog = document.querySelector<HTMLDialogElement>('[data-kk-cook-dialog]');
  const cookOpenBtn = document.querySelector<HTMLButtonElement>('[data-kk-cook-open]');
  const cookForm = document.querySelector<HTMLFormElement>('[data-kk-cook-form]');
  const cookError = document.querySelector<HTMLElement>('[data-kk-cook-error]');

  cookOpenBtn?.addEventListener('click', () => {
    if (cookError) cookError.hidden = true;
    cookDialog?.showModal();
  });

  cookDialog?.querySelectorAll<HTMLElement>('[data-kk-dialog-close]').forEach((btn) => {
    btn.addEventListener('click', () => {
      cookDialog.close();
    });
  });

  cookForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    const recipeId = cookForm.dataset['recipeId'];
    if (!recipeId) return;

    const ratingRaw =
      cookForm.querySelector<HTMLSelectElement>('select[name="rating"]')?.value ?? '';
    const noteRaw =
      cookForm.querySelector<HTMLTextAreaElement>('textarea[name="personalNote"]')
        ?.value ?? '';

    void api
      .post<NotebookResponse>(`/recipes/${recipeId}/cook`, {
        rating: ratingRaw !== '' ? Number(ratingRaw) : null,
        personalNote: noteRaw.trim() !== '' ? noteRaw.trim() : null,
      })
      .then((res) => {
        syncRecipeNotebookUi(res.notebook);
        cookDialog?.close();
      })
      .catch((err: unknown) => {
        if (cookError) {
          cookError.textContent = getErrorMessage(err);
          cookError.hidden = false;
        }
      });
  });

  const tagsWrap = document.querySelector<HTMLElement>('[data-kk-recipe-tags]');
  if (tagsWrap) {
    const recipeId = tagsWrap.dataset['recipeId'];
    tagsWrap
      .querySelectorAll<HTMLInputElement>('[data-kk-recipe-tag-checkbox]')
      .forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
          if (!recipeId) return;
          const tagIds = [
            ...tagsWrap.querySelectorAll<HTMLInputElement>(
              '[data-kk-recipe-tag-checkbox]:checked',
            ),
          ].map((el) => el.value);

          void api
            .put<NotebookResponse>(`/recipes/${recipeId}/tags`, { tagIds })
            .then((res) => {
              syncRecipeNotebookUi(res.notebook);
            });
        });
      });
  }
};

const mountTagManagers = (): void => {
  const tagsDialog = document.querySelector<HTMLDialogElement>('[data-kk-tags-dialog]');
  document
    .querySelectorAll<HTMLElement>('[data-kk-tags-dialog-open]')
    .forEach((openBtn) => {
      openBtn.addEventListener('click', () => {
        tagsDialog?.showModal();
      });
    });

  tagsDialog?.querySelectorAll<HTMLElement>('[data-kk-dialog-close]').forEach((btn) => {
    btn.addEventListener('click', () => {
      tagsDialog.close();
    });
  });

  document.querySelectorAll<HTMLElement>('[data-kk-tag-manager]').forEach((manager) => {
    const listEl = manager.querySelector<HTMLUListElement>('[data-kk-tag-list]');
    const createForm = manager.querySelector<HTMLFormElement>(
      '[data-kk-tag-create-form]',
    );
    const errorEl = manager.querySelector<HTMLElement>('[data-kk-tag-error]');
    const hiddenColor = manager.querySelector<HTMLInputElement>('[data-kk-tag-color]');

    manager.querySelectorAll<HTMLButtonElement>('[data-kk-swatch]').forEach((swatch) => {
      swatch.addEventListener('click', () => {
        const hex = swatch.dataset['kkSwatch'] ?? '#4F46E5';
        if (hiddenColor) hiddenColor.value = hex;
        manager.querySelectorAll<HTMLElement>('[data-kk-swatch]').forEach((s) => {
          s.classList.toggle('is-selected', s === swatch);
        });
      });
    });

    listEl?.addEventListener('click', (event) => {
      const delBtn = (event.target as Element | null)?.closest<HTMLButtonElement>(
        '[data-kk-tag-delete]',
      );
      if (!delBtn) return;
      const tagId = delBtn.dataset['kkTagDelete'];
      if (!tagId) return;

      if (errorEl) errorEl.hidden = true;
      void api
        .delete(`/me/tags/${tagId}`)
        .then(() => {
          delBtn.closest('li')?.remove();
        })
        .catch((err: unknown) => {
          if (errorEl) {
            errorEl.textContent = getErrorMessage(err);
            errorEl.hidden = false;
          }
        });
    });

    createForm?.addEventListener('submit', (event) => {
      event.preventDefault();
      if (errorEl) errorEl.hidden = true;

      const labelInput = createForm.querySelector<HTMLInputElement>(
        'input[name="label"]',
      );
      const colorInput = createForm.querySelector<HTMLInputElement>(
        'input[name="colorHex"]',
      );
      const label = labelInput?.value.trim() ?? '';
      const colorHex = colorInput?.value.trim() ?? '#4F46E5';
      if (label === '') return;

      void api
        .post<UserTag>('/me/tags', { label, colorHex })
        .then((created) => {
          if (listEl) {
            const li = document.createElement('li');
            li.dataset['tagId'] = created.id;

            const dot = document.createElement('span');
            dot.className = 'kk-tag-dot';
            dot.style.backgroundColor = created.colorHex;
            li.appendChild(dot);

            const nameSpan = document.createElement('span');
            nameSpan.textContent = created.label;
            li.appendChild(nameSpan);

            const del = document.createElement('button');
            del.type = 'button';
            del.className = 'btn btn-ghost btn-sm';
            del.dataset['kkTagDelete'] = created.id;
            del.setAttribute('aria-label', `Supprimer ${created.label}`);
            del.textContent = '✕';
            li.appendChild(del);

            listEl.appendChild(li);
          }
          if (labelInput) labelInput.value = '';
        })
        .catch((err: unknown) => {
          if (errorEl) {
            errorEl.textContent = getErrorMessage(err);
            errorEl.hidden = false;
          }
        });
    });
  });
};

const mountPreferencesEnhancements = (): void => {
  const deleteBox = document.querySelector<HTMLElement>('[data-kk-delete-account]');
  if (!deleteBox) return;

  const requestBtn = deleteBox.querySelector<HTMLButtonElement>(
    '[data-kk-delete-request]',
  );
  const confirmForm = deleteBox.querySelector<HTMLFormElement>(
    '[data-kk-delete-confirm-form]',
  );
  const errorEl = deleteBox.querySelector<HTMLElement>('[data-kk-delete-error]');

  requestBtn?.addEventListener('click', () => {
    if (errorEl) errorEl.hidden = true;
    requestBtn.disabled = true;
    void api
      .post('/me/delete-request')
      .then(() => {
        if (confirmForm) confirmForm.hidden = false;
        requestBtn.textContent = 'Renvoyer un code par e-mail';
        requestBtn.disabled = false;
      })
      .catch((err: unknown) => {
        if (errorEl) {
          errorEl.textContent = getErrorMessage(err);
          errorEl.hidden = false;
        }
        requestBtn.disabled = false;
      });
  });
};

export const mountNotebookAndAccount = (): void => {
  mountRecipeShowNotebook();
  mountTagManagers();
  mountPreferencesEnhancements();
};
