// =============================================================================
// api/client.ts — Client HTTP interne Kookly (exclusivement via core-ts fetchAPI)
// -----------------------------------------------------------------------------
// Authentification par session Symfony (cookie HttpOnly) + jeton CSRF lu dans
// <meta name="csrf-token"> et transmis dans l'en-tête X-CSRF-Token.
// =============================================================================

import { ApiError, fetchAPI, sanitize } from 'core-ts';

export interface ApiErrorBody {
  message?: string;
  code?: string;
  errors?: Record<string, string[]>;
}

export type QueryValue =
  | string
  | number
  | boolean
  | null
  | undefined
  | readonly (string | number)[];

export const getCsrfToken = (): string =>
  document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

/**
 * Supprime les accents, ligatures (œ/æ) et signes diacritiques d'une requête de recherche
 * avant l'envoi HTTP afin d'éviter tout problème d'orthographe ou d'encodage URL.
 */
export const normalizeSearchQuery = (raw: string): string =>
  sanitize(
    raw
      .replace(/[Œœ]/g, 'oe')
      .replace(/[Ææ]/g, 'ae')
      .replace(/[’'-]+/g, ' '),
  )
    .replace(/[^a-z0-9\s]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();

/** Sérialise les paramètres de requête au format Symfony #[MapQueryString] (diets[]=VEGAN). */
export const toQueryString = (params: Record<string, QueryValue> = {}): string => {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === '') continue;
    if (Array.isArray(value)) {
      for (const item of value) {
        search.append(`${key}[]`, String(item));
      }
    } else if (key === 'q' && typeof value === 'string') {
      const normalized = normalizeSearchQuery(value);
      if (normalized !== '') {
        search.append(key, normalized);
      }
    } else {
      search.append(key, String(value));
    }
  }
  const query = search.toString();
  return query !== '' ? `?${query}` : '';
};

export interface InternalRequestOptions {
  body?: unknown;
  query?: Record<string, QueryValue>;
}

const STATUS_MESSAGES: Record<number, string> = {
  400: 'La requête est invalide.',
  401: 'Votre session a expiré. Veuillez vous reconnecter.',
  403: "Action refusée ou jeton de sécurité expiré. Rechargez la page.",
  404: 'Élément introuvable.',
  408: 'Le serveur met trop de temps à répondre. Réessayez.',
  409: 'Cette action entre en conflit avec des données existantes.',
  413: 'Le fichier envoyé est trop volumineux.',
  422: 'Certaines informations saisies sont invalides.',
  429: 'Trop de tentatives rapprochées. Patientez quelques instants.',
  502: 'Service momentanément indisponible. Réessayez plus tard.',
  503: 'Service momentanément indisponible. Réessayez plus tard.',
};

export const apiRequest = async <T>(
  method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  path: string,
  options: InternalRequestOptions = {},
): Promise<T> => {
  const headers: Record<string, string> = {};
  if (method !== 'GET') {
    const csrf = getCsrfToken();
    if (csrf !== '') {
      headers['X-CSRF-Token'] = csrf;
    }
  }

  const response = await fetchAPI<T>(`/api${path}${toQueryString(options.query)}`, {
    method,
    headers,
    body: options.body as BodyInit | undefined,
    retries: method === 'GET' ? 1 : 0,
  });

  return response.data;
};

export const api = {
  get: <T>(path: string, query?: Record<string, QueryValue>): Promise<T> =>
    apiRequest<T>('GET', path, { query }),
  post: <T>(path: string, body?: unknown): Promise<T> =>
    apiRequest<T>('POST', path, { body }),
  put: <T>(path: string, body?: unknown): Promise<T> =>
    apiRequest<T>('PUT', path, { body }),
  patch: <T>(path: string, body?: unknown): Promise<T> =>
    apiRequest<T>('PATCH', path, { body }),
  delete: <T = void>(path: string, body?: unknown): Promise<T> =>
    apiRequest<T>('DELETE', path, { body }),
};

export const getErrorMessage = (
  error: unknown,
  fallback = 'Une erreur inattendue est survenue.',
): string => {
  if (error instanceof ApiError) {
    if (error.isNetworkError()) {
      return 'Impossible de joindre le serveur. Vérifiez votre connexion.';
    }
    const body = error.data as ApiErrorBody | undefined;
    const firstFieldError = Object.values(body?.errors ?? {})
      .flat()
      .find((msg) => typeof msg === 'string' && msg !== '');
    if (firstFieldError) return firstFieldError;
    if (typeof body?.message === 'string' && body.message !== '') {
      return body.message;
    }
    return (
      STATUS_MESSAGES[error.status] ??
      (error.status >= 500
        ? 'Une erreur interne est survenue. Réessayez plus tard.'
        : fallback)
    );
  }
  return error instanceof Error && error.message !== '' ? error.message : fallback;
};

export const getFieldErrors = (error: unknown): Record<string, string> => {
  if (!(error instanceof ApiError)) return {};
  const errors = (error.data as ApiErrorBody | undefined)?.errors ?? {};
  return Object.fromEntries(
    Object.entries(errors).map(([field, messages]) => [field, messages[0] ?? '']),
  );
};
