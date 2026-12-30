import './theme_switcher';

import { describe, expect, it } from 'vitest';

describe('theme_switcher', () => {
  it('applique le thème clair par défaut au chargement initial', () => {
    expect(document.documentElement.getAttribute('data-ui-theme')).toBe('light');
    expect(localStorage.getItem('ds-theme')).toBe('light');
  });

  it('bascule en thème sombre au clic sur un contrôle [data-theme-switcher]', () => {
    document.body.innerHTML = `
      <div data-theme-switcher>
        <button type="button" data-value="light"></button>
        <button type="button" data-value="dark"></button>
      </div>
    `;
    document.dispatchEvent(new Event('DOMContentLoaded'));
    document.querySelector<HTMLButtonElement>('[data-value="dark"]')!.click();

    expect(document.documentElement.getAttribute('data-ui-theme')).toBe('dark');
    expect(localStorage.getItem('ds-theme')).toBe('dark');
  });
});
