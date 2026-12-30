# Kookly — Spécifications et directives d’implémentation

Monolithe Symfony de recettes, de planification hebdomadaire des repas et de génération de listes de courses anti-gaspi.

## Sommaire

1. [Produit et périmètres](#1-produit-et-périmètres)
2. [Stack et contraintes](#2-stack-et-contraintes)
3. [Arborescence](#3-arborescence)
4. [Modèle de données](#4-modèle-de-données)
5. [Règles métier](#5-règles-métier)
6. [SEO et indexation](#6-seo-et-indexation)
7. [Routes et endpoints](#7-routes-et-endpoints)

---

## 1. Produit et périmètres

| Zone | URL | Accès | Indexation |
| --- | --- | --- | --- |
| Publique | `/`, `/recettes/*` | Tous les visiteurs | Indexée |
| Authentification | `/login`, `/register`, `/verify-email` | Visiteurs | `noindex` |
| Espace membre | `/mon-espace/*` | `ROLE_USER` | `noindex` |
| Back-office | `/admin/*` | `ROLE_ADMIN` | `noindex` |

### Zone publique (SEO)

- Parcourir le catalogue et consulter les fiches recettes (`/recettes/{slug}`).
- Filtrer par catégorie ou par régime public.
- Utiliser le sélecteur de parts.
- Les actions personnalisées (*Ajouter au planning*, *Sauvegarder*, *Comparer avec mon frigo*) s’affichent en mode « teaser » et invitent à se connecter ou à créer un compte.

### Espace membre

- **Onboarding :** restrictions alimentaires, filtres Halal/Casher, objectif nutritionnel, ingrédients bannis.
- **Frigo et placards :** matching selon le stock et les restrictions, et **Shuffle**.
- **Carnet :** *À tester* / *Déjà fait*, notes, mémos, pastilles colorées façon Finder.
- **Planning hebdomadaire :** gestion des restes.
- **Liste de courses :** agrégée par rayon.
- **Feuille de Frigo :** impression A4 paysage.
- **Mode Cuisine plein écran :** étapes, minuteur, ingrédients cochables.

### Back-office

- Dashboard.
- Référentiel d’ingrédients (icônes emoji ou SVG inline).
- Éditeur de recettes (`DRAFT` / `PUBLISHED`).

---

## 2. Stack et contraintes

| Domaine | Choix |
| --- | --- |
| Backend | PHP 8.4, Symfony 8.1, Doctrine ORM, `core-php` |
| Base de données | MySQL 8.4 / MariaDB |
| Authentification | Session Symfony native : formulaire, vérification e-mail, 2FA par code e-mail |
| Rendu | Twig (SSR) |
| TypeScript | Vanilla, mode `strict`, compilé avec **esbuild**, `core-ts` |
| Styles | Dart Sass, `sf-p05-design-system`, thème **Indigo** `#4F46E5` |
| Impression | `window.print()` et `@media print` (`assets/scss/_print-fridge.scss`) |

**Interactivité :** les actions fréquentes (cocher un ingrédient du frigo, modifier le planning, basculer un favori) passent par des endpoints JSON internes `/api/*`, protégés par la session Symfony et un jeton CSRF, appelés en `fetch` via `core-ts`.

**Exclusions :**

- Pas de JWT, de SSO multi-SPA ni de CORS.
- Pas de jQuery.
- Aucun outillage front Symfony : ni Symfony UX, ni Turbo, ni Stimulus, ni AssetMapper, ni Webpack Encore. Bundling et compilation passent uniquement par esbuild et Dart Sass.
- Pas de BEM : classes du design system et classes sémantiques préfixées `kk-`.

---

## 3. Arborescence

```text
kookly/
├── assets/
│   ├── scss/          # design system, _kookly-tokens.scss, _print-fridge.scss
│   └── ts/
│       ├── domain/    # Calculs purs : recipe-scaler, pantry-matcher,
│       │              # shopping-aggregator, ingredient-icon
│       ├── api/       # Appels fetch internes (session) via core-ts
│       └── features/  # frigo, planning, mode-cuisine, carnet, admin-recipe
├── config/
├── data/              # kookly_ingredients_110.json, kookly_recipes_400.json
├── public/
│   └── data/          # ingredients-icons.json (généré)
├── src/
│   ├── Command/
│   ├── Controller/
│   │   ├── Public/    # Home, Catalogue, RecipeShow, Sitemap
│   │   ├── Auth/      # Login, Register, VerifyEmail, TwoFactor
│   │   ├── App/       # Onboarding, Pantry, Notebook, MealPlan
│   │   ├── Api/       # Endpoints JSON internes
│   │   └── Admin/     # Dashboard, IngredientAdmin, RecipeAdmin
│   ├── Dto/
│   ├── Entity/
│   ├── Enum/
│   ├── Presenter/
│   ├── Repository/
│   ├── Service/       # Recipe, MealPlan, Notebook, Account, Admin,
│   │                  # Auth, Ingredient, Seo
│   └── Twig/          # ingredient_icon(), helpers d'affichage
└── templates/
    ├── base.html.twig
    ├── public/        # Pages indexées et JSON-LD
    ├── auth/
    ├── app/           # Frigo, planning, carnet, mode cuisine
    └── admin/
```

---

## 4. Modèle de données

Entités Doctrine. Les identifiants sont des UUID v7.

### `User`

| Champ | Type | Détail |
| --- | --- | --- |
| `id` | UUID v7 | |
| `email` | string | Unique |
| `password` | string | |
| `roles` | array | `ROLE_USER`, `ROLE_ADMIN` |
| `isVerified` | bool | |
| `defaultServings` | int | Défaut : `2` |
| `nutritionalGoal` | enum `NutritionalGoal` | `BALANCE`, `WEIGHT_LOSS`, `MUSCLE_GAIN` |
| `defaultDiets` | JSON de `DietTag` | `VEGAN`, `GLUTEN_FREE`, `LACTOSE_FREE`, `LEGUME_FREE`, `MUSHROOM_FREE`, `HALAL`, `KOSHER` |
| `excludedIngredientIds` | JSON d’UUID | Ingrédients bannis définitivement |

### `Ingredient`

| Champ | Type | Détail |
| --- | --- | --- |
| `id` | UUID v7 | |
| `name` | string | |
| `slug` | string | Unique |
| `aisle` | enum `IngredientAisle` | `PRODUCE`, `GROCERY`, `FRESH`, `PROTEIN`, `PANTRY` |
| `isPantryStaple` | bool | `true` pour sel, poivre, eau, huile neutre, épices de base |
| `compatibleDiets` | JSON de `DietTag` | Régimes publics |
| `dietaryFlags` | JSON d’`IngredientFlag` | `PORK`, `ALCOHOL`, `SHELLFISH`, `MEAT`, `DAIRY` |
| `icon` | `?string` (`TEXT`) | Emoji natif ou `<svg>…</svg>` sanitisé |

### `Recipe`

| Champ | Type ou valeurs |
| --- | --- |
| `id` | UUID v7 |
| `title`, `slug` | string (`slug` unique) |
| `description` | text |
| `status` | `DRAFT`, `PUBLISHED` |
| `category` | `STARTER`, `MAIN`, `DESSERT` |
| `difficulty` | 1 à 5 |
| `prepTimeMinutes`, `cookTimeMinutes` | durées en minutes |
| `baseServings`, `kcalPerServing` | portions et calories par portion |
| `isWeightLoss` | bool |
| `image` | chemin relatif à `public/` |
| `steps` | JSON `[{ order, instruction, durationMinutes? }]` |
| `createdAt`, `updatedAt` | dates |

### `RecipeIngredient`

| Champ | Type ou valeurs |
| --- | --- |
| `recipe`, `ingredient` | relations |
| `quantity` | float |
| `unit` | `G`, `ML`, `PIECE`, `TBSP`, `TSP`, `PINCH` |
| `isScalable` | bool |

### Données du membre

| Entité | Champs |
| --- | --- |
| `UserPantry` | `user`, `ingredient`, `updatedAt` |
| `UserRecipe` | `user`, `recipe`, `status` (`BOOKMARKED`, `COOKED`), `rating` (1 à 5), `personalNote`, `cookedCount`, `lastCookedAt`, `tags` (vers `UserTag[]`) |
| `UserTag` | `user`, `label`, `colorHex` |
| `MealPlanSlot` | `user`, `date`, `mealType` (`LUNCH`, `DINNER`, `BAKING`), `recipe`, `servings`, `isLeftover` |

---

## 5. Règles métier

### 5.1 Régimes d’une recette

Ils ne sont **jamais stockés** sur la recette : `RecipeDietResolver` les déduit dynamiquement.

`DietTag::isPublicBadge(): bool` sépare deux familles :

| Famille | Valeurs | Affichage |
| --- | --- | --- |
| Badges publics (`true`) | `VEGAN`, `GLUTEN_FREE`, `LACTOSE_FREE`, `LEGUME_FREE`, `MUSHROOM_FREE` | Sur les cartes recettes |
| Filtres invisibles (`false`) | `HALAL`, `KOSHER` | Onboarding et préférences uniquement, **jamais** en badge |

### 5.2 Exclusions Halal et Casher

Le moteur s’appuie sur `Ingredient.dietaryFlags`.

| Filtre | Une recette est exclue si elle contient |
| --- | --- |
| `HALAL` | au moins un ingrédient `PORK` ou `ALCOHOL` |
| `KOSHER` | `PORK` ou `SHELLFISH`, **ou** à la fois `MEAT` et `DAIRY` |

### 5.3 Icônes d’ingrédients

- **Génération :** `IngredientIconsExporter` écrit `public/data/ingredients-icons.json` à l’import (`kookly:import:ingredients`) et à chaque modification dans `/admin`.
- **Rendu Twig :** `ingredient_icon(slug, name)` lit le dictionnaire en cache serveur et insère l’emoji ou le SVG sanitisé dans le HTML.
- **Rendu TypeScript :** un seul `fetch` de `/data/ingredients-icons.json`, mis en cache dans `sessionStorage`, pour le frigo et la liste de courses.

---

## 6. SEO et indexation

- **Recettes publiées :** rendu serveur Twig, URL canonique, balises OpenGraph.
- **JSON-LD :** `JsonLdRecipeBuilder` génère un `<script type="application/ld+json">` conforme à [schema.org/Recipe](https://schema.org/Recipe) :
  - nom, description, image en URL absolue ;
  - `prepTime`, `cookTime`, `totalTime` au format ISO 8601 ;
  - `recipeYield`, `recipeIngredient`, `recipeInstructions`, `nutrition.calories`.
- **Sitemap :** `GET /sitemap.xml` liste les recettes `PUBLISHED` et les pages de catégories publiques, avec `lastmod`.
- **Noindex :** `<meta name="robots" content="noindex, nofollow">` obligatoire sur toutes les pages d’authentification, `/mon-espace/*` et `/admin/*`.

---

## 7. Routes et endpoints

### Pages HTML (Twig)

| Zone | Routes |
| --- | --- |
| Public | `GET /` · `GET /recettes` · `GET /recettes/{slug}` · `GET /recettes/categorie/{category}` · `GET /sitemap.xml` |
| Auth | `GET\|POST /login` · `GET\|POST /login/verify` · `GET\|POST /register` · `GET /verify-email` · `POST /logout` |
| Membre | `GET /mon-espace/onboarding` · `/frigo` · `/carnet` · `/planning` · `/preferences` (sous `/mon-espace`) |
| Admin | `GET /admin` · `GET\|POST /admin/ingredients/*` · `GET\|POST /admin/recettes/*` |

### API JSON interne (session, CSRF, `ROLE_USER`)

| Méthode | Endpoint |
| --- | --- |
| `PATCH` | `/api/me/preferences` |
| `PUT` | `/api/me/pantry` |
| `GET` | `/api/recipes/match` |
| `GET` | `/api/recipes/shuffle` |
| `POST` | `/api/recipes/{id}/bookmark` |
| `POST` | `/api/recipes/{id}/cook` |
| `PUT` | `/api/recipes/{id}/tags` |
| `GET` | `/api/meal-plan?week=YYYY-Www` |
| `POST` | `/api/meal-plan/slots` |
| `POST` | `/api/meal-plan/slots/{id}/duplicate-leftover` |
| `DELETE` | `/api/meal-plan/slots/{id}` |
| `GET` | `/api/meal-plan/shopping-list?week=YYYY-Www` |
