import { beforeEach, describe, expect, it } from 'vitest';
import { mountCookingMode } from './cooking-mode';
import { mountRecipeShow } from './recipe-show';

describe('mountRecipeShow & mountCookingMode', () => {
  beforeEach(() => {
    document.body.innerHTML = `
      <div
        data-kk-servings-stepper
        data-base-servings="2"
        data-kcal-per-serving="350"
        data-servings="2"
      >
        <button type="button" data-kk-servings-dec>−</button>
        <output data-kk-servings-output>2 parts</output>
        <button type="button" data-kk-servings-inc>+</button>
      </div>
      <span data-kk-total-kcal>700</span>
      <span data-kk-ingredient-qty data-base-qty="150" data-scalable="1" data-unit-label="g">150 g</span>
      <span data-kk-ingredient-qty data-base-qty="1" data-scalable="0" data-unit-label="pincée(s)">1 pincée(s)</span>

      <button type="button" data-kk-cooking-open>Mode Cuisine</button>
      <div
        data-kk-cooking-modal
        hidden
        data-steps='[{"order":1,"instruction":"Émincer les oignons."},{"order":2,"instruction":"Mijoter à feu doux.","durationMinutes":12}]'
      >
        <span data-kk-cooking-progress></span>
        <p data-kk-cooking-step-count></p>
        <p data-kk-cooking-instruction></p>
        <button type="button" data-kk-cooking-step-timer hidden></button>
        <button type="button" data-kk-cooking-prev>Préc</button>
        <button type="button" data-kk-cooking-next>Suiv</button>
        <button type="button" data-kk-cooking-close>Fermer</button>
        <div data-kk-timer>
          <p data-kk-timer-display>05:00</p>
          <button type="button" data-kk-timer-preset="10">10 min</button>
          <button type="button" data-kk-timer-toggle>Démarrer</button>
          <button type="button" data-kk-timer-reset>Reset</button>
        </div>
        <span data-kk-cooking-servings>2</span>
      </div>
    `;
  });

  it('recalcule les quantités scalables, garde les doses fixes et met à jour les calories', () => {
    mountRecipeShow();

    const inc = document.querySelector<HTMLButtonElement>('[data-kk-servings-inc]')!;
    inc.click();
    inc.click(); // 2 -> 4 parts

    expect(document.querySelector('[data-kk-servings-output]')?.textContent).toBe('4 parts');
    expect(document.querySelector('[data-kk-total-kcal]')?.textContent).toBe('1400');
    expect(document.querySelector('[data-kk-cooking-servings]')?.textContent).toBe('4');

    const qtys = document.querySelectorAll('[data-kk-ingredient-qty]');
    expect(qtys[0]?.textContent).toBe('300 g');
    expect(qtys[1]?.textContent).toBe('1 pincée(s)');
  });

  it('ouvre le Mode Cuisine, navigue entre les étapes et affiche le minuteur dédié', () => {
    mountCookingMode();

    const modal = document.querySelector<HTMLElement>('[data-kk-cooking-modal]')!;
    expect(modal.hidden).toBe(true);

    document.querySelector<HTMLButtonElement>('[data-kk-cooking-open]')!.click();
    expect(modal.hidden).toBe(false);
    expect(document.querySelector('[data-kk-cooking-step-count]')?.textContent).toBe('Étape 1 / 2');
    expect(document.querySelector('[data-kk-cooking-instruction]')?.textContent).toBe('Émincer les oignons.');
    expect(document.querySelector<HTMLElement>('[data-kk-cooking-step-timer]')?.hidden).toBe(true);

    document.querySelector<HTMLButtonElement>('[data-kk-cooking-next]')!.click();
    expect(document.querySelector('[data-kk-cooking-step-count]')?.textContent).toBe('Étape 2 / 2');
    expect(document.querySelector<HTMLElement>('[data-kk-cooking-step-timer]')?.hidden).toBe(false);
    expect(document.querySelector('[data-kk-cooking-step-timer]')?.textContent).toContain('12 min');

    document.querySelector<HTMLButtonElement>('[data-kk-cooking-close]')!.click();
    expect(modal.hidden).toBe(true);
  });
});
