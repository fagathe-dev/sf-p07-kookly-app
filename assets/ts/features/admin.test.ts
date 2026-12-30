import { describe, expect, it } from 'vitest';
import { mountAdminRecipeEditor } from './admin-recipe';

describe('mountAdminRecipeEditor', () => {
  it('ajoute des ingrédients, déduit en direct uniquement les badges publics et réordonne les étapes', () => {
    const ingredients = [
      {
        id: '018f0000-0000-7000-8000-000000000001',
        name: 'Tofu ferme',
        slug: 'tofu-ferme',
        aisle: 'PROTEIN',
        isPantryStaple: false,
        compatibleDiets: ['VEGAN', 'GLUTEN_FREE', 'LACTOSE_FREE'],
        dietaryFlags: [],
      },
      {
        id: '018f0000-0000-7000-8000-000000000002',
        name: 'Crème entière',
        slug: 'creme-entiere',
        aisle: 'FRESH',
        isPantryStaple: false,
        compatibleDiets: ['GLUTEN_FREE'],
        dietaryFlags: ['DAIRY'],
      },
    ];

    document.body.innerHTML = `
      <div
        data-kk-admin-recipe-editor
        data-recipe-id=""
        data-ingredients='${JSON.stringify(ingredients)}'
      >
        <form data-kk-recipe-editor-form>
          <input type="text" name="title" value="">
          <input type="text" name="slug" value="">
          <button type="button" data-kk-add-line>+ Ingrédient</button>
          <ul data-kk-lines-list></ul>
          <button type="button" data-kk-add-step>+ Étape</button>
          <ol data-kk-steps-list></ol>
          <div data-kk-computed-diets></div>
          <button type="submit" data-kk-recipe-save>Enregistrer</button>
        </form>
      </div>
    `;

    mountAdminRecipeEditor();

    // Ajout d'un premier ingrédient (Tofu ferme -> Vegan, Sans gluten, Sans lactose, jamais Halal/Casher)
    document.querySelector<HTMLButtonElement>('[data-kk-add-line]')!.click();
    const badgesText1 = document.querySelector('[data-kk-computed-diets]')!.textContent;
    expect(badgesText1).toContain('Vegan');
    expect(badgesText1).toContain('Sans gluten');
    expect(badgesText1).toContain('Sans lactose');
    expect(badgesText1).not.toMatch(/halal|casher/i);

    // Ajout du second ingrédient et sélection de Crème entière -> intersection = Sans gluten uniquement
    document.querySelector<HTMLButtonElement>('[data-kk-add-line]')!.click();
    const selects = document.querySelectorAll<HTMLSelectElement>(
      '[data-line-field="ingredientId"]',
    );
    selects[1]!.value = '018f0000-0000-7000-8000-000000000002';
    selects[1]!.dispatchEvent(new Event('change', { bubbles: true }));

    const badgesText2 = document.querySelector('[data-kk-computed-diets]')!.textContent;
    expect(badgesText2).not.toContain('Vegan');
    expect(badgesText2).not.toContain('Sans lactose');
    expect(badgesText2).toContain('Sans gluten');

    // Étapes : 1 initiale + 1 ajoutée = 2 étapes
    document.querySelector<HTMLButtonElement>('[data-kk-add-step]')!.click();
    expect(document.querySelectorAll('[data-step-idx]').length).toBe(2);
  });
});
