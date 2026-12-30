// =============================================================================
// main.ts — Point d'entrée TypeScript de Kookly (→ public/js/main.js)
// -----------------------------------------------------------------------------
// Chargé en module ESM après le main.js du design system (CDN DESIGN_SYSTEM_URL).
// Monte les interactions génériques Kookly (blocs repliables sur mobile, tiroir
// mobile, impression) et charge dynamiquement les modules features/ présents
// dans le DOM courant (chunks séparés via esbuild splitting).
// =============================================================================

const initCollapsibles = (): void => {
  document.addEventListener('click', (event) => {
    const toggle = (event.target as Element | null)?.closest<HTMLButtonElement>(
      '[data-kk-collapse-toggle]',
    );
    if (!toggle) return;

    const container = toggle.closest<HTMLElement>('.kk-collapsible');
    if (!container) return;

    const nextOpen = !container.classList.contains('is-open');
    container.classList.toggle('is-open', nextOpen);
    toggle.setAttribute('aria-expanded', String(nextOpen));
  });
};

const initDrawer = (): void => {
  const drawer = document.querySelector<HTMLElement>('[data-kk-drawer]');
  const overlay = document.querySelector<HTMLElement>('[data-kk-drawer-overlay]');
  if (!drawer || !overlay) return;

  const isOpen = (): boolean => drawer.classList.contains('is-open');

  const setOpen = (open: boolean): void => {
    drawer.hidden = !open;
    drawer.classList.toggle('is-open', open);
    overlay.classList.toggle('is-visible', open);
    document
      .querySelectorAll<HTMLElement>('[data-kk-drawer-open]')
      .forEach((btn) => {
        btn.classList.toggle('is-active', open);
        btn.setAttribute('aria-expanded', String(open));
        btn.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
        const icon = btn.querySelector<HTMLElement>('[data-kk-toggle-icon]');
        if (icon) {
          icon.className = open ? 'ri-close-line' : 'ri-menu-line';
        }
      });
  };

  document.addEventListener('click', (event) => {
    const target = event.target as Element | null;
    if (target?.closest('[data-kk-drawer-open]')) {
      setOpen(!isOpen());
    } else if (
      target?.closest('[data-kk-drawer-close]') ||
      target === overlay
    ) {
      setOpen(false);
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && isOpen()) {
      setOpen(false);
    }
  });
};

const initPrintTriggers = (): void => {
  document.addEventListener('click', (event) => {
    const btn = (event.target as Element | null)?.closest<HTMLElement>(
      '[data-kk-print]',
    );
    if (btn) {
      event.preventDefault();
      window.print();
    }
  });
};

const mountFeatures = (): void => {
  if (document.querySelector('[data-kk-servings-stepper]')) {
    void import('./features/recipe-show').then((m) => {
      m.mountRecipeShow();
    });
  }
  if (document.querySelector('[data-kk-cooking-modal]')) {
    void import('./features/cooking-mode').then((m) => {
      m.mountCookingMode();
    });
  }
  if (document.querySelector('[data-kk-onboarding]')) {
    void import('./features/onboarding').then((m) => {
      m.mountOnboarding();
    });
  }
  if (document.querySelector('[data-kk-fridge-root]')) {
    void import('./features/fridge').then((m) => {
      m.mountFridge();
    });
  }
  if (
    document.querySelector(
      '[data-kk-bookmark-toggle], [data-kk-tag-manager], [data-kk-preferences-root], [data-kk-delete-account]',
    )
  ) {
    void import('./features/notebook').then((m) => {
      m.mountNotebookAndAccount();
    });
  }
  if (document.querySelector('[data-kk-planning-root]')) {
    void import('./features/planning').then((m) => {
      m.mountPlanning();
    });
  }
  if (document.querySelector('[data-kk-admin-ingredients]')) {
    void import('./features/admin-ingredients').then((m) => {
      m.mountAdminIngredients();
    });
  }
  if (document.querySelector('[data-kk-admin-recipes-list], [data-kk-admin-recipe-editor]')) {
    void import('./features/admin-recipe').then((m) => {
      m.mountAdminRecipesList();
      m.mountAdminRecipeEditor();
    });
  }
};

const initApp = (): void => {
  initCollapsibles();
  initDrawer();
  initPrintTriggers();
  mountFeatures();
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initApp);
} else {
  initApp();
}
