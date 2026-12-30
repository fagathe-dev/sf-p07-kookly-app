export type IngredientIconMap = Record<string, string>;

export type ParsedIngredientIcon =
  | { type: 'svg'; content: string }
  | { type: 'emoji'; content: string };

export const DEFAULT_FALLBACK_EMOJI = '🥘';
const SESSION_CACHE_KEY = 'kk-ingredient-icons-v1';

let memoryCache: IngredientIconMap | null = null;
let pendingFetch: Promise<IngredientIconMap> | null = null;

export const sanitizeSvg = (raw: string): string =>
  raw
    .replace(/<script[\s\S]*?>[\s\S]*?<\/script\s*>/gi, '')
    .replace(/<script[^>]*\/?>/gi, '')
    .replace(/<foreignObject[\s\S]*?<\/foreignObject\s*>/gi, '')
    .replace(/\son[a-z]+\s*=\s*"[^"]*"/gi, '')
    .replace(/\son[a-z]+\s*=\s*'[^']*'/gi, '')
    .replace(/\son[a-z]+\s*=\s*[^\s>]+/gi, '')
    .replace(/(href|src)\s*=\s*(["'])\s*(?:javascript|data|https?):[^"']*\2/gi, '');

export const resolveIngredientIcon = (
  slug: string,
  iconMap: IngredientIconMap,
  inlineOverride?: string | null,
): ParsedIngredientIcon => {
  const raw = (inlineOverride ?? iconMap[slug] ?? '').trim();
  if (!raw) return { type: 'emoji', content: DEFAULT_FALLBACK_EMOJI };
  if (raw.toLowerCase().startsWith('<svg')) {
    return { type: 'svg', content: sanitizeSvg(raw) };
  }
  return { type: 'emoji', content: raw };
};

export const renderIngredientIconElement = (
  slug: string,
  name: string,
  iconMap: IngredientIconMap,
  size: 'sm' | 'md' | 'lg' = 'md',
  inlineOverride?: string | null,
): HTMLSpanElement => {
  const span = document.createElement('span');
  span.className =
    size === 'md'
      ? 'kk-ingredient-icon'
      : `kk-ingredient-icon kk-ingredient-icon-${size}`;
  if (name.trim()) {
    span.setAttribute('role', 'img');
    span.setAttribute('aria-label', name.trim());
  } else {
    span.setAttribute('aria-hidden', 'true');
  }

  const resolved = resolveIngredientIcon(slug, iconMap, inlineOverride);
  if (resolved.type === 'svg') {
    span.innerHTML = resolved.content;
  } else {
    span.textContent = resolved.content;
  }
  return span;
};

/**
 * Un seul `fetch('/data/ingredients-icons.json')` par session navigateur, mis en cache
 * en mémoire et dans `sessionStorage` (kookly-specifications.md §5.3).
 */
export const loadIngredientIcons = async (
  forceRefresh = false,
): Promise<IngredientIconMap> => {
  if (!forceRefresh && memoryCache) {
    return memoryCache;
  }

  if (!forceRefresh) {
    try {
      const cached = sessionStorage.getItem(SESSION_CACHE_KEY);
      if (cached) {
        const parsed = JSON.parse(cached) as IngredientIconMap;
        memoryCache = parsed;
        return parsed;
      }
    } catch {
      // sessionStorage indisponible ou JSON altéré
    }
  }

  if (!forceRefresh && pendingFetch) {
    return pendingFetch;
  }

  pendingFetch = fetch('/data/ingredients-icons.json', {
    headers: { Accept: 'application/json' },
  })
    .then(async (response) => {
      if (!response.ok) return {};
      const map = (await response.json()) as IngredientIconMap;
      memoryCache = map;
      try {
        sessionStorage.setItem(SESSION_CACHE_KEY, JSON.stringify(map));
      } catch {
        // Quota dépassé
      }
      return map;
    })
    .catch(() => ({}))
    .finally(() => {
      pendingFetch = null;
    });

  return pendingFetch;
};
