// =============================================================================
// theme_switcher.ts — Mode d'affichage auto | clair | sombre (→ public/js/theme_switcher.js)
// -----------------------------------------------------------------------------
// Repris de FinClair, adapté à l'identité claire Kookly (Indigo #4F46E5, fond #F8FAFC) :
// - Chargé dans le <head> en script classique BLOQUANT (pas de type="module") ;
// - Clair par défaut ('light') si aucune préférence enregistrée ;
// - Même clé localStorage ('ds-theme') et mêmes valeurs ('auto' | 'light' | 'dark')
//   que le design system sf-p05-design-system.
// =============================================================================

(() => {
  const STORAGE_KEY = 'ds-theme';
  const DEFAULT_MODE: Mode = 'light';
  const THEME_COLORS: Record<Theme, string> = { light: '#f8fafc', dark: '#0b1120' };

  type Mode = 'auto' | 'light' | 'dark';
  type Theme = 'light' | 'dark';

  const systemDark =
    typeof window.matchMedia === 'function'
      ? window.matchMedia('(prefers-color-scheme: dark)')
      : null;
  const isMode = (value: unknown): value is Mode =>
    value === 'auto' || value === 'light' || value === 'dark';

  const readMode = (): Mode => {
    try {
      const stored = localStorage.getItem(STORAGE_KEY);
      if (isMode(stored)) return stored;
      localStorage.setItem(STORAGE_KEY, DEFAULT_MODE);
    } catch {
      // Stockage indisponible : mode par défaut
    }
    return DEFAULT_MODE;
  };

  const resolve = (mode: Mode): Theme =>
    mode === 'dark' || (mode === 'auto' && Boolean(systemDark?.matches))
      ? 'dark'
      : 'light';

  const apply = (mode: Mode): void => {
    const theme = resolve(mode);
    document.documentElement.setAttribute('data-ui-theme', theme);
    document
      .querySelector('meta[name="theme-color"]')
      ?.setAttribute('content', THEME_COLORS[theme]);
  };

  const syncSwitchers = (mode: Mode): void => {
    document
      .querySelectorAll<HTMLElement>('[data-theme-switcher] [data-value]')
      .forEach((option) => {
        const checked = option.dataset.value === mode;
        option.setAttribute('aria-checked', String(checked));
        option.classList.toggle('active', checked);
        option.tabIndex = checked ? 0 : -1;
      });
  };

  const setMode = (mode: Mode): void => {
    try {
      localStorage.setItem(STORAGE_KEY, mode);
    } catch {
      // Préférence non mémorisée : le thème s'applique quand même
    }
    apply(mode);
    syncSwitchers(mode);
    document.dispatchEvent(
      new CustomEvent('ds:theme-change', { detail: { mode, theme: resolve(mode) } }),
    );
  };

  apply(readMode());

  document.addEventListener('DOMContentLoaded', () => {
    syncSwitchers(readMode());

    document.addEventListener('click', (event) => {
      const option = (event.target as Element | null)?.closest<HTMLElement>(
        '[data-theme-switcher] [data-value]',
      );
      if (option && isMode(option.dataset.value)) setMode(option.dataset.value);
    });

    document.addEventListener('ds:change', (event) => {
      const target = event.target as Element | null;
      const value = (event as CustomEvent<{ value?: string } | null>).detail?.value;
      if (target?.closest('[data-theme-switcher]') && isMode(value)) setMode(value);
    });

    systemDark?.addEventListener('change', () => {
      if (readMode() === 'auto') apply('auto');
    });

    window.addEventListener('storage', (event) => {
      if (event.key !== STORAGE_KEY) return;
      const mode = isMode(event.newValue) ? event.newValue : DEFAULT_MODE;
      apply(mode);
      syncSwitchers(mode);
    });
  });
})();
