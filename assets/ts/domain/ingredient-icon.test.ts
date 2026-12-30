import { describe, expect, it } from 'vitest';

import {
  DEFAULT_FALLBACK_EMOJI,
  renderIngredientIconElement,
  resolveIngredientIcon,
} from './ingredient-icon';

describe('resolveIngredientIcon', () => {
  const icons = {
    avocat: '🥑',
    courgette: '<svg viewBox="0 0 64 64"><rect width="10" height="10"/></svg>',
  };

  it('résout un emoji, un SVG, puis le repli 🥘', () => {
    expect(resolveIngredientIcon('avocat', icons)).toEqual({
      type: 'emoji',
      content: '🥑',
    });
    expect(resolveIngredientIcon('courgette', icons).type).toBe('svg');
    expect(resolveIngredientIcon('inconnu', icons)).toEqual({
      type: 'emoji',
      content: DEFAULT_FALLBACK_EMOJI,
    });
  });

  it('privilégie la surcharge inline (aperçu admin)', () => {
    expect(resolveIngredientIcon('avocat', icons, '🍐')).toEqual({
      type: 'emoji',
      content: '🍐',
    });
  });

  it('retire scripts, gestionnaires d’événements, foreignObject et URL javascript:', () => {
    const { content } = resolveIngredientIcon(
      'x',
      {},
      '<svg onload="alert(1)" onclick=\'x()\'><script>alert(2)</script><a href="javascript:alert(3)"><rect/></a><foreignObject><div/></foreignObject></svg>',
    );
    expect(content).not.toMatch(/onload|onclick|<script|javascript:|foreignObject/i);
  });

  it('construit un élément DOM accessible', () => {
    const el = renderIngredientIconElement('avocat', 'Avocat', icons, 'lg');
    expect(el.classList.contains('kk-ingredient-icon-lg')).toBe(true);
    expect(el.getAttribute('aria-label')).toBe('Avocat');
    expect(el.textContent).toBe('🥑');
  });
});
