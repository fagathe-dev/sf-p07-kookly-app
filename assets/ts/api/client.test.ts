import { ApiError } from 'core-ts';
import { describe, expect, it } from 'vitest';
import {
  getCsrfToken,
  getErrorMessage,
  getFieldErrors,
  normalizeSearchQuery,
  toQueryString,
} from './client';

describe('api/client helpers', () => {
  it('sérialise les tableaux en diets[]=A&diets[]=B et ignore les vides', () => {
    const qs = toQueryString({
      diets: ['VEGAN', 'HALAL'],
      q: 'curry',
      category: '',
      tagId: undefined,
    });
    expect(qs).toBe('?diets%5B%5D=VEGAN&diets%5B%5D=HALAL&q=curry');
    expect(toQueryString({})).toBe('');
  });

  it('supprime les accents et ligatures du paramètre q avant appel API (/api/recipes/match)', () => {
    expect(normalizeSearchQuery('Crème brûlée d’œufs')).toBe('creme brulee d oeufs');
    expect(toQueryString({ q: 'Tarte aux pêches' })).toBe('?q=tarte+aux+peches');
    expect(toQueryString({ q: '   ' })).toBe('');
  });

  it('lit le jeton CSRF depuis <meta name="csrf-token">', () => {
    document.head.innerHTML = '<meta name="csrf-token" content="tok_123">';
    expect(getCsrfToken()).toBe('tok_123');
  });

  it('extrait en priorité les erreurs de champ françaises puis le message API', () => {
    const dummyRes = new Response(null, { status: 422 });
    const validationErr = new ApiError(422, 'Unprocessable', 'Validation failed', dummyRes, {
      message: 'Données invalides.',
      code: 'validation_failed',
      errors: {
        email: ['Cette adresse e-mail est déjà utilisée.'],
      },
    });
    expect(getErrorMessage(validationErr)).toBe('Cette adresse e-mail est déjà utilisée.');
    expect(getFieldErrors(validationErr)).toEqual({
      email: 'Cette adresse e-mail est déjà utilisée.',
    });

    const csrfErr = new ApiError(403, 'Forbidden', 'Forbidden', new Response(null, { status: 403 }), {
      message: 'Jeton CSRF invalide ou expiré.',
      code: 'invalid_csrf_token',
    });
    expect(getErrorMessage(csrfErr)).toBe('Jeton CSRF invalide ou expiré.');
  });
});
