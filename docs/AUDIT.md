# Audit de migration — Kookly (Monorepo API + 2 SPA React → Monolithe Symfony 8.1 SSR)

- **Source (lecture seule) :** `D:\workspace\sf-react-p08-kookly-app`
- **Destination :** `D:\workspace\sf-p07-kookly-app`
- **Référence chaîne d'assets & UI :** `D:\workspace\sf-p04-finclair-app\docs\{assets,catalogue-ui}.md`
- **Spécifications cibles lues :** `kookly-migration.prompt.md`, `SKILL.md`, `kookly-specifications.md`

---

## 1. Inventaire de l'existant

### 1.1. Versions et moteurs

| Brique | Source (`sf-react-p08-kookly-app`) | Destination actuelle (`sf-p07-kookly-app`) | Cible visée |
| --- | --- | --- | --- |
| PHP | `>=8.4` (exécuté en **8.4.12**) | `>=8.4` (8.4.12) | **PHP 8.4** (`declare(strict_types=1);`) |
| Symfony | **8.1.\*** (8.1.12) | **8.1.\*** (8.1.14) | **Symfony 8.1** |
| Doctrine | `doctrine/orm` `^3.8`, `doctrine-bundle` `^3.4`, `migrations-bundle` `^4.0` | Installés (`orm` `^3.8`, `doctrine-bundle` `^3.4`, `migrations-bundle` `^4.0`) | Identique (UUID v7, migrations générées) |
| SGBD | MySQL `8.4.3` (`utf8mb4`, `BINARY(16)` pour UUID) | MySQL `8.4` (à configurer dans `.env`) | **MySQL 8.4** |
| Node / npm | `node >=22`, `npm >=11` (workspaces npm) | Non initialisé (pas encore de `package.json`) | Projet unique à la racine (modèle **FinClair**) |
| Front build | Vite `^8.4.0`, React `^19.3.1`, Babel React Compiler | `asset-mapper`, `stimulus-bundle`, `ux-turbo` **supprimés** | **esbuild `^0.28`** + **Dart Sass `^1.99`** (scripts Node FinClair) |
| TypeScript | `~6.0.3` (`strict`, `noUncheckedIndexedAccess`) | Non installé | **TypeScript `^6.0.3`** (`strict`, `noUncheckedIndexedAccess`) |
| Tests | PHPUnit `^13.4` + `dama/doctrine-test-bundle` `^8.8` ; Vitest `^4.1.4` | PHPUnit `^13.5`, `browser-kit`, `css-selector` | PHPUnit `^13.5` (+ `dama/doctrine-test-bundle`) & Vitest `^4.1.4` |

### 1.2. Dépendances Backend (`api/composer.json` vs `sf-p07-kookly-app/composer.json`)

| Package | Source (`api/`) | Destination actuelle | Action cible (Lot 1) |
| --- | --- | --- | --- |
| `fagathe-dev/core-php` (`^1.1.5`, VCS GitHub) | Oui | Non | **Installer** (`composer require fagathe-dev/core-php`) |
| `symfony/uid` (`8.1.*`) | Oui | Non | **Installer** (requis pour `Uuid::v7()` et `UuidType`) |
| `symfony/clock` (`8.1.*`) | Oui | Non | **Installer** (`ClockInterface` exigé par `SKILL.md`) |
| `symfony/lock` (`8.1.*`) | Oui | Non | **Installer** (`LockFactory` exigé par `AGENTS.md` / `SKILL.md`) |
| `symfony/rate-limiter` (`8.1.*`) | Oui | Non | **Installer** (protection login, 2FA, e-mails publics) |
| `doctrine/doctrine-fixtures-bundle` (`^4.3`, dev) | Oui | Non | **Installer en `--dev`** (`AppFixtures`) |
| `dama/doctrine-test-bundle` (`^8.8`, dev) | Oui | Non | **Installer en `--dev`** (isolation transactionnelle PHPUnit) |
| `phpstan/phpstan` + `phpstan-symfony` (dev, modèle FinClair) | Non | Non | **Recommandé en `--dev`** (aligné sur `npm run lint` de FinClair) |
| `lexik/jwt-authentication-bundle` (`^3.2`) | Oui | Non | **Abandonné** (interdit : pas de JWT) |
| `nelmio/cors-bundle` (`^2.6`) | Oui | Non | **Abandonné** (interdit : monolithe même origine, pas de CORS) |
| `symfony/asset-mapper`, `stimulus-bundle`, `ux-turbo` | Non | **Déjà retirés** | Déjà désinstallés à la demande de l'utilisateur |
| `symfony/asset` (`8.1.*`) | Oui | Oui | **Conserver** (fonction Twig `asset('css/app.css')`, `asset('js/main.js')`) |
| `symfony/doctrine-messenger`, `symfony/notifier` | Oui (inutilisés en pratique, mails synchrones) | Oui (issus du squelette initial) | Optionnel : retirer ou laisser inactifs (les e-mails partent en **synchrone**) |

### 1.3. Dépendances Frontend (Workspaces React source vs chaîne FinClair cible)

- **Source :** 3 packages npm (`packages/kookly-front-core`, `kookly_app`, `kookly_admin`) dépendant de `react`, `react-dom`, `react-router`, `styled-components`, `zustand`, `zod`, `core-react`, `core-ts`, `vite`, `@rolldown/plugin-babel`.
- **Cible (modèle FinClair `docs/assets.md` & `package.json`) :**
  - `dependencies` : uniquement `core-ts` (`github:fagathe-dev/core-ts#master` ou commit épinglé).
  - `devDependencies` : `esbuild`, `sass`, `concurrently`, `typescript`, `vitest`, `jsdom`, `eslint`, `@eslint/js`, `typescript-eslint`, `globals`, `stylelint`, `stylelint-config-standard-scss`.
  - Design system `sf-p05-design-system` : chargé en **CDN** via `DESIGN_SYSTEM_URL` (`ds-icons.css`, `ds-ui-kit.css`, `js/main.js`) + copie locale en lecture seule de `assets/scss/abstracts/` (aucune sortie CSS) et surcharge du thème Indigo dans `assets/scss/themes/_kookly-tokens.scss`.

### 1.4. Entités Doctrine, Enums et Migrations (`api/`)

**11 entités existantes** (toutes en UUID v7 `BINARY(16)`, propriétés privées, méthodes métier nommées, sans setters génériques) :

| Entité (`api/src/Entity/`) | Table | Colonnes & relations clés | Statut cible |
| --- | --- | --- | --- |
| `User` | `users` | `id`, `email` (unique), `password`, `roles` (JSON), `defaultServings` (défaut `2`), `nutritionalGoal`, `defaultDiets` (JSON), `excludedIngredientIds` (JSON), `onboardingCompletedAt`, `firstname`, `lastname`, `avatar` (`avatar_url`), `emailVerifiedAt`, `createdAt`, `updatedAt` | **Reprise** (voir §5 sur les colonnes profil) |
| `Ingredient` | `ingredients` | `id`, `name`, `slug` (unique), `aisle`, `isPantryStaple`, `compatibleDiets` (JSON), `icon` (`LONGTEXT` nullable) | **Reprise + ajout `dietaryFlags` (JSON d'`IngredientFlag`)** |
| `Recipe` | `recipes` | `id`, `title`, `slug` (unique), `description`, `status` (indexé), `category`, `difficulty` (1..5), `prepTimeMinutes`, `cookTimeMinutes`, `baseServings`, `kcalPerServing`, `isWeightLoss`, `image` (`image_url`), `steps` (JSON), `ingredients` (`OneToMany` orphanRemoval), `createdAt`, `updatedAt` | **Reprise** |
| `RecipeIngredient` | `recipe_ingredients` | `id`, `recipe` (`CASCADE`), `ingredient` (sans cascade : blocage 409), `quantity` (`float`), `unit`, `isScalable`, `alternatives` (`VARCHAR(180)` nullable) | **Reprise** (voir §5 pour `alternatives`) |
| `UserPantry` | `user_pantry` | `id`, `user` (`CASCADE`), `ingredient` (`CASCADE`), `updatedAt` ; unique `(user_id, ingredient_id)` | **Reprise** |
| `UserRecipe` | `user_recipes` | `id`, `user` (`CASCADE`), `recipe` (`CASCADE`), `status`, `rating` (1..5), `personalNote`, `cookedCount`, `lastCookedAt`, `tags` (`ManyToMany` `user_recipe_tags`) ; unique `(user_id, recipe_id)` | **Reprise** |
| `UserTag` | `user_tags` | `id`, `user` (`CASCADE`), `label` (40), `colorHex` (7) | **Reprise** |
| `MealPlanSlot` | `meal_plan_slots` | `id`, `user` (`CASCADE`), `date` (`date_immutable`), `mealType`, `recipe` (`CASCADE`), `servings`, `isLeftover` ; index `(user_id, date)` | **Reprise** |
| `UserRequest` | `user_requests` | `id`, `user` (`CASCADE`), `type`, `tokenHash` (HMAC-SHA256), `codeHash` (HMAC-SHA256), `payload` (JSON), `failedAttempts`, `expiresAt`, `usedAt`, `createdAt` | **Reprise** (sert à la vérification e-mail, au 2FA e-mail, au reset MDP, etc.) |
| `UserClientSession` | `user_client_sessions` | Sessions JWT par `(user, clientApp, browserHash, tokenJti)` | **Abandon proposé** (remplacé par la session native Symfony) |
| `SsoTicket` | `sso_tickets` | Tickets SSO opaques 30 s entre `kookly_app` et `kookly_admin` | **Abandon proposé** (interdit : pas de SSO multi-SPA) |

**10 Enums PHP (`api/src/Enum/`) :**
- `DietTag` : `VEGAN`, `GLUTEN_FREE`, `LACTOSE_FREE`, `LEGUME_FREE`, `MUSHROOM_FREE` → **à enrichir** avec `HALAL`, `KOSHER` et `isPublicBadge(): bool`.
- *(Nouveau en cible)* `IngredientFlag` : `PORK`, `ALCOHOL`, `SHELLFISH`, `MEAT`, `DAIRY`.
- `IngredientAisle` : `PRODUCE`, `GROCERY`, `FRESH`, `PROTEIN`, `PANTRY`.
- `RecipeCategory` : `STARTER`, `MAIN`, `DESSERT`, `PASTRY` (voir §5 divergence spec).
- `RecipePublishStatus` : `DRAFT`, `PUBLISHED`.
- `MeasurementUnit` : `G`, `ML`, `PIECE`, `TBSP`, `TSP`, `PINCH`.
- `NutritionalGoal` : `BALANCE`, `WEIGHT_LOSS`, `MUSCLE_GAIN`.
- `UserRecipeStatus` : `BOOKMARKED`, `COOKED`.
- `MealSlotType` : `LUNCH`, `DINNER`, `BAKING`.
- `UserRequestType` : `EMAIL_VERIFICATION`, `TWO_FACTOR_LOGIN`, `PASSWORD_RESET`, `EMAIL_CHANGE`, `ACCOUNT_DELETION`.
- `ClientApp` (`APP`, `ADMIN`) : **abandon proposé** (lié au JWT/SSO multi-SPA).

**Migration existante :** `api/migrations/Version20261128004141.php` (schéma initial complet). En cible, une nouvelle migration initiale propre sera **générée via `php bin/console make:migration`** (sans `sso_tickets` ni `user_client_sessions`, et avec `ingredients.dietary_flags`).

### 1.5. Routes et Contrôleurs API source (35 endpoints dans 7 contrôleurs)

- **`HealthCheckController`** : `GET /health-check` (vérification DB `SELECT 1` + écriture `var/`).
- **`AuthController` (`/api`)** : `POST /register`, `POST /verify-email`, `POST /resend-verification`, `POST /login` (étape 1 → 202 + challenge 2FA), `POST /login/verify` (étape 2 → JWT), `POST /login/resend`, `POST /forgot-password`, `POST /reset-password`, `POST /confirm-email-change`, `POST /logout`.
- **`SsoController` (`/api/sso`)** : `POST /initiate`, `POST /exchange` *(à abandonner)*.
- **`MeController` (`/api/me`, `ROLE_USER`)** : `GET /api/me`, `PATCH /preferences`, `PUT /pantry`, `PATCH /profile`, `PUT /email`, `PUT /password`, `POST /avatar`, `POST /delete-request`, `DELETE /api/me`, `POST /tags`, `PUT /tags/{id}`, `DELETE /tags/{id}`.
- **`RecipeController` (`/api`, `ROLE_USER`)** : `GET /ingredients`, `GET /recipes`, `GET /recipes/shuffle`, `GET /recipes/{id}`, `POST /recipes/{id}/bookmark`, `POST /recipes/{id}/cook`, `PUT /recipes/{id}/tags`.
- **`MealPlanController` (`/api/meal-plan`, `ROLE_USER`)** : `GET /api/meal-plan`, `POST /slots`, `POST /slots/{id}/duplicate-leftover`, `DELETE /slots/{id}`, `GET /shopping-list`.
- **`Admin\AdminController` (`/api/admin`, `ROLE_ADMIN`)** : `GET /stats`, `GET|POST /ingredients`, `PUT|DELETE /ingredients/{id}`, `GET|POST /recipes`, `GET|PUT|DELETE /recipes/{id}`, `PATCH /recipes/{id}/status`, `POST /media/recipe-image`.

### 1.6. Services, Presenters, Mailers, Listeners et Commandes (`api/src/`)

- **Services métier :**
  - `Recipe\` : `RecipeDietResolver`, `RecipeScaler`, `RecipeCatalog`.
  - `MealPlan\` : `IsoWeek`, `MealPlanner`, `ShoppingListBuilder`.
  - `Notebook\` : `NotebookManager`.
  - `Ingredient\` : `IngredientIconValidator`, `IngredientIconsExporter`.
  - `Account\` : `AccountManager`, `ProfileService`.
  - `Admin\` : `CatalogStats`, `IngredientAdmin`, `RecipeWriter`, `RecipeImageUploader`.
  - `Auth\` : `AuthService`, `UserRequestManager`, `PasswordPolicy`, `SecretDecoder`, `AdminUserManager` (`#[AsAlias(AdminUserManagerInterface::class)]`).
  - `Sso\` *(à abandonner)* : `SsoManager`, `ClientUrlResolver`.
- **Médias :** `Media\MediaPath`, `Media\PublicUrlGenerator`.
- **Presenters :** `AccountPresenter`, `CatalogPresenter`, `MealPlanPresenter`.
- **E-mails transactionnels (`core-php` `AbstractMailerHandler`) :** `MailDispatcher` + 5 couples DTO/Handler (`AccountVerification`, `RegistrationConfirmed`, `OtpCode`, `ForgotPassword`, `EmailChangeVerification`) + 5 gabarits Twig sous `api/templates/emails/auth/*.html.twig` s'appuyant sur `@CorePhp/layout.html.twig`.
- **Listeners & Sécurité :** `ApiExceptionListener` (rendu JSON `{ message, code, errors? }`), `IngredientIconsListener` (régénère `public/data/ingredients-icons.json` sur `postFlush` Doctrine dès qu'un `Ingredient` change), `AuthSessionIssuer` / `BrowserFingerprint` / `CurrentClientSession` / `JwtSessionListener` *(spécifiques JWT/SSO)*.
- **Commandes console :**
  - `kookly:import:ingredients` (`ImportIngredientsCommand`)
  - `kookly:import:recipes` (`ImportRecipesCommand`)
  - `kookly:import:catalog` (`ImportCatalogCommand`)
  - `kookly:sso:cleanup` (`CleanupSsoCommand` → *à remplacer ou adapter en purge des `UserRequest` expirées*)
  - `core-php:create-admin-user` (fournie par `core-php`, branchée sur `AdminUserManager`).

### 1.7. Écrans, composants, hooks et modules Front (`kookly_app`, `kookly_admin`, `kookly-front-core`)

- **`packages/kookly-front-core`** :
  - `domain/` (**TS pur, zéro React, directement réutilisable**) : `recipe-scaler.ts`, `pantry-matcher.ts`, `shopping-aggregator.ts`, `session-filters.ts`, `week.ts`, `ingredient-icon.ts`, et leurs tests Vitest (`domain.test.ts`, `ingredient-icon.test.ts`).
  - `enums/` & `types/` : miroirs TS stricts (`as const`) et tous les libellés français (`DIET_LABELS`, `AISLE_LABELS`, `UNIT_LABELS`, etc.).
  - `api/` : client HTTP sur `fetchAPI` de `core-ts` (`getErrorMessage`, `getFieldErrors`, `toQueryString`) + endpoints typés.
  - `auth/` : store JWT Zustand *(à abandonner)*, `schemas.ts` (Zod), `secret.ts` (encodage base64).
  - `hooks/` : `use-fullscreen-cooking.ts` (Fullscreen API + Screen Wake Lock + raccourcis clavier `←`/`→`/`Espace`/`Échap`), `use-kitchen-timer.ts` (compte à rebours + presets `5/10/15/20 min`), `use-ingredient-icons.tsx` (cache mémoire + `sessionStorage` de `/data/ingredients-icons.json`), `use-theme-mode.ts`, `use-floating-menu.ts`, `use-query.ts`, `use-sso-*`.
  - `ui/` : `AuthLayout`, `LoginPage` (2 étapes mot de passe + OTP 6 chiffres + compte à rebours 30 s), `PasswordPages` (`ForgotPasswordPage`, `ResetPasswordPage`), `SsoCallbackPage`, `Collapsible`, `CustomSelect`, `IngredientIcon`, `KooklyLogo`, `RecipeImage` (visuel SVG de repli par catégorie en cas d'image absente), `ThemeSwitch`, `UserMenu`, `feedback` (`Alert`, `Field`, `Modal`, `ConfirmDialog`, `EmptyState`, `Spinner`).
  - `styles/` : `_kookly-tokens.scss` (palette Indigo `#4F46E5` clair + sombre), `_kookly-base.scss`, `kookly.scss` ; `assets/auth-bg.svg`, `assets/logo-mark.svg`.
- **`kookly_app` (SPA membre)** :
  - Layouts & stores : `AppLayout.tsx` (navbar + tabbar mobile), `stores/session.ts` (filtres de session & Mode Invités), `stores/ingredients.ts`.
  - Pages : `OnboardingPage.tsx` (3 étapes + raccourci Profil Couple), `ExplorerPage.tsx` (3 modes : *Explorer*, *Frigo & Placards*, *Mon carnet* + *Shuffle*), `RecipePage.tsx` (sélecteur de parts temps réel, tuiles ingrédients, carnet/pastilles, modales), `PlanningPage.tsx` (semainier Lun–Dim, encart Gâteaux, report des restes, liste de courses et transfert des achats cochés vers le frigo), `PrintFridgePage.tsx` (A4 paysage), `PrintShoppingPage.tsx` (A4 portrait), `ProfilePage.tsx`, `AccountPages.tsx` (`RegisterPage`, `VerifyEmailPage`, `ConfirmEmailChangePage`).
  - Composants : `RecipeCard`, `DietPills`, `IngredientPicker`, `CookingMode`, `CookedModal`, `TagManager`, `AddToPlanModal`, `RecipePickerModal`, `ShoppingList`.
  - Styles : `app.scss`, `_print-fridge.scss`.
- **`kookly_admin` (SPA back-office)** :
  - `AdminLayout.tsx`, `DashboardPage.tsx`, `IngredientsPage.tsx` (table filtrable/paginée + modale CRUD + aperçu temps réel icône emoji/SVG), `RecipesPage.tsx` (filtres statut/catégorie/difficulté, bascule publication, duplication, suppression), `RecipeEditorPage.tsx` (éditeur 2 colonnes, upload d'image, lignes d'ingrédients dynamiques avec aperçu temps réel des régimes déduits, étapes ordonnées avec minuteur), `Pagination.tsx`, `admin.scss`.

### 1.8. Tests, Fixtures, Données et Médias

- **Tests backend (`api/tests/`) :**
  - Unitaires : `RecipeScalerTest` (6 cas), `IngredientIconValidatorTest` (11 cas), `MediaPathTest` (10 cas).
  - Fonctionnels (`ApiTestCase` + `DAMA\DoctrineTestBundle`) : `AuthTwoFactorTest` (8 scénarios), `CatalogAndPlanningTest` (10 scénarios), `SsoTest` (7 scénarios).
- **Tests frontend (`packages/kookly-front-core/src/domain/`) :**
  - `domain.test.ts` (15 tests : `scaleIngredient`, `computeRecipeDiets`, `computeRecipeMatch`, `buildShoppingList`, semaine ISO, filtres de session).
  - `ingredient-icon.test.ts` (7 tests : `resolveIngredientIcon`, sanitisation SVG XSS, `safeRedirectPath`, `encodeSecret`, `getErrorMessage`/`getFieldErrors`, `toQueryString`).
- **Fixtures (`AppFixtures.php`) :** importe tous les ingrédients et recettes JSON, ajoute 2 recettes `DRAFT` de démonstration et crée 3 comptes vérifiés (`admin@kookly.test` / `Admin123!`, `couple@kookly.test` / `Couple123!` avec profil Couple + 3 pastilles + 8 entrées carnet + 7 ingrédients frigo + 7 créneaux planning, `nouveau@kookly.test` / `Nouveau123!` non onboardé).
- **Données & médias :**
  - `data/kookly_ingredients_110.json` (**248 ingrédients** réels, tous avec `icon` emoji ou SVG inline, 130 Ko).
  - `data/kookly_recipes_part1.json` à `part4.json` (**600 recettes publiées**, 150 par fichier, ~2,1 Mo au total : 320 `MAIN`, 155 `DESSERT`, 101 `STARTER`, 24 `PASTRY`).
  - `api/public/data/ingredients-icons.json` (dictionnaire généré des 248 icônes).
  - `api/public/images/recipes/*.svg` (**600 illustrations SVG** correspondant aux `imageUrl` des 600 recettes).
  - `packages/kookly-front-core/assets/logo-mark.svg`, `auth-bg.svg`, et favicons (`favicon.svg`, `favicon.ico`, `apple-touch-icon.png`).

---

## 2. Règles métier relevées dans le code source (et écarts avec la cible)

### 2.1. Parts et mise à l'échelle (Parité PHP ↔ TypeScript)
- **Fichiers d'origine :** `api/src/Service/Recipe/RecipeScaler.php`, `api/src/Entity/RecipeIngredient.php`, `packages/kookly-front-core/src/domain/recipe-scaler.ts`, `packages/kookly-front-core/src/domain/session-filters.ts`.
- **Règles :**
  1. Si `isScalable === false` (levure, bicarbonate, épices à dose fixe), `baseServings <= 0` ou `targetServings === baseServings`, la quantité de base est retournée intacte.
  2. Sinon `raw = quantity * targetServings / baseServings`, arrondi par `RecipeScaler::round()` / `roundQuantity()` :
     - `value <= 0` → `0` ;
     - `0 < value < 10` → arrondi au **0,5 le plus proche**, avec un plancher de **`0.5`** (jamais `0` pour une quantité positive) ;
     - `value >= 10` → arrondi à **l'entier** le plus proche (`round()`).
  3. Calories totales affichées : `Math.round(kcalPerServing * targetServings)`.
  4. Parts par défaut d'un compte : `User::DEFAULT_SERVINGS = 2` (modifiable de 1 à 12 dans le profil, sélecteur fiche recette borné de 1 à 24).
  5. **Mode Invités** (`session-filters.ts`) : désactive temporairement les filtres de régimes de la session (`effectiveDiets = []`) et passe les parts de session à **`4`** (`GUEST_MODE_SERVINGS = 4`), avec un bandeau proposant *« Réinitialiser selon mon profil »* dès qu'un écart avec le profil existe.

### 2.2. Régimes alimentaires et ingrédients bannis
- **Fichiers d'origine :** `api/src/Service/Recipe/RecipeDietResolver.php`, `api/src/Service/Recipe/RecipeCatalog.php`, `api/src/Enum/DietTag.php`, `packages/kookly-front-core/src/domain/recipe-scaler.ts` (`computeRecipeDiets`), `kookly_app/src/pages/OnboardingPage.tsx`.
- **Règles dans le code source :**
  1. Les régimes d'une recette ne sont **jamais stockés** en base : ils sont toujours calculés dynamiquement par intersection des `Ingredient.compatibleDiets` de tous les ingrédients de la recette.
  2. Une recette **sans ingrédient** n'est compatible avec **aucun** régime (`[]`).
  3. Raccourci **Profil Couple** (onboarding étape 1) : sélectionne simultanément `VEGAN` + `GLUTEN_FREE` + `LACTOSE_FREE`.
  4. **Exclusion stricte des ingrédients bannis (`User.excludedIngredientIds`)** : dans `RecipeCatalog::isVisibleTo()`, toute recette non publiée ou contenant au moins un ingrédient banni par l'utilisateur est systématiquement exclue côté serveur (catalogue, fiche recette → 404, shuffle, ajout au planning), **même lorsque tous les filtres de régimes sont désactivés (Mode Invités)**.

### 2.3. Filtres invisibles Halal et Casher (Nouveauté des spécifications cibles)
- **Fichiers de référence :** absents du code source `sf-react-p08-kookly-app` ; spécifiés dans `sf-p07-kookly-app/SKILL.md` et `sf-p07-kookly-app/kookly-specifications.md` (§4, §5.1, §5.2).
- **Règles cibles à implémenter :**
  1. `DietTag` distingue les **badges publics** (`VEGAN`, `GLUTEN_FREE`, `LACTOSE_FREE`, `LEGUME_FREE`, `MUSHROOM_FREE` → `isPublicBadge() === true`) et les **filtres invisibles** (`HALAL`, `KOSHER` → `isPublicBadge() === false`).
  2. **Interdit absolu :** ne jamais afficher de badge « Halal » ou « Casher » sur une carte recette, une fiche recette publique/membre ou un JSON-LD SEO ; ils n'apparaissent que dans l'onboarding et les préférences/filtres utilisateur.
  3. `Ingredient` porte `dietaryFlags` (JSON d'`IngredientFlag` : `PORK`, `ALCOHOL`, `SHELLFISH`, `MEAT`, `DAIRY`).
  4. `RecipeDietResolver` déduit aussi `HALAL` et `KOSHER` à partir des `dietaryFlags` de l'ensemble des ingrédients de la recette (une recette sans ingrédient reste à `[]`) :
     - **`HALAL` exclu** si au moins un ingrédient possède `PORK` **ou** `ALCOHOL` ;
     - **`KOSHER` exclu** si au moins un ingrédient possède `PORK` **ou** `SHELLFISH`, **ou** si la recette combine au moins un ingrédient `MEAT` **et** au moins un ingrédient `DAIRY`.

### 2.4. Moteur « Frigo & Placards » et Shuffle
- **Fichiers d'origine :** `packages/kookly-front-core/src/domain/pantry-matcher.ts`, `api/src/Service/Account/AccountManager.php` (`syncPantry`), `api/src/Service/Recipe/RecipeCatalog.php` (`shuffle`).
- **Règles :**
  1. Les produits de placard (`Ingredient.isPantryStaple === true` : sel, poivre, eau, huiles de base, épices courantes) sont **ignorés** dans le calcul de compatibilité Frigo et masqués du sélecteur d'ingrédients du frigo (`hideStaples`). Les doublons d'un même `ingredientId` dans une recette sont dédupliqués.
  2. Si une recette ne comporte que des produits de placard (`total === 0`), `ratio = 1` et `isReady = true`.
  3. Badge affiché : `« 100 % prêt »` si `missing.length === 0`, sinon `« X/Y ingrédients »` avec détail des manquants.
  4. Tri de pertinence (`sortByPantryMatch`) : `ratio` décroissant → nombre d'ingrédients manquants croissant → titre alphabétique français (`localeCompare('fr')`).
  5. **Shuffle** (`RecipeCatalog::shuffle`) : tire aléatoirement (`random_int`) une recette publiée visible et compatible avec les régimes actifs, soit dans tout le catalogue (`mode=ALL`), soit uniquement parmi les recettes déjà cuisinées par le membre (`mode=COOKED`), en excluant `excludeId` si au moins 2 candidats existent.

### 2.5. Carnet personnel et pastilles colorées
- **Fichiers d'origine :** `api/src/Entity/UserRecipe.php`, `api/src/Entity/UserTag.php`, `api/src/Service/Notebook/NotebookManager.php`.
- **Règles :**
  1. Deux statuts : `BOOKMARKED` (*À tester*) et `COOKED` (*Déjà fait*).
  2. `markCooked` passe le statut à `COOKED`, incrémente `cookedCount`, met à jour `lastCookedAt`, borne la note `rating` entre `1` et `5` (si fournie) et enregistre `personalNote` (trim, `null` si vide).
  3. **Préservation de l'historique au retrait de « À tester » (`unbookmark`)** : si l'utilisateur décoche *À tester* sur une recette ayant `cookedCount > 0`, l'entrée **n'est pas supprimée** mais repasse au statut `COOKED` ; elle n'est supprimée de `user_recipes` que si `cookedCount === 0`.
  4. Les pastilles (`UserTag` : libellé + couleur hexadécimale majuscule `#RRGGBB`) sont propres à chaque utilisateur ; lors d'un `replaceTags`, tout `tagId` n'appartenant pas à l'utilisateur courant est silencieusement ignoré. Poser une pastille sur une recette absente du carnet crée automatiquement l'entrée en `BOOKMARKED`.

### 2.6. Planning hebdomadaire et gestion des restes
- **Fichiers d'origine :** `api/src/Service/MealPlan/IsoWeek.php`, `api/src/Service/MealPlan/MealPlanner.php`, `api/src/Entity/MealPlanSlot.php`, `packages/kookly-front-core/src/domain/week.ts`.
- **Règles :**
  1. Semaine au format ISO 8601 `YYYY-Www` (`Lundi` 00:00 → `Dimanche`).
  2. Unicité par repas principal : un seul créneau autorisé par couple `(date, LUNCH)` ou `(date, DINNER)` — enregistrer sur un créneau occupé le remplace. En revanche, plusieurs créneaux `BAKING` (*Gâteaux de la semaine*) sont autorisés sur la même semaine.
  3. **Report des restes (`duplicateLeftover`)** :
     - Autorisé uniquement sur un créneau `LUNCH` ou `DINNER` non-reste (`isLeftover === false`) dont `servings > user.defaultServings`.
     - Parts reportées : `X = slot.servings - user.defaultServings`.
     - Créneau cible (`nextMeal`) : `LUNCH` → `DINNER` du même jour ; `DINNER` → `LUNCH` du lendemain (`+1 day`, y compris du dimanche soir vers le lundi de la semaine suivante).
     - Si le créneau suivant est déjà occupé : erreur **409 Conflict** (`next_slot_taken`, *« Le repas suivant est déjà planifié. »*).

### 2.7. Liste de courses et transfert vers le frigo (Parité PHP ↔ TypeScript)
- **Fichiers d'origine :** `api/src/Service/MealPlan/ShoppingListBuilder.php`, `packages/kookly-front-core/src/domain/shopping-aggregator.ts`, `kookly_app/src/pages/PlanningPage.tsx`.
- **Règles :**
  1. Les créneaux de restes (`isLeftover === true`) sont **totalement ignorés** (déjà achetés et cuisinés lors du repas initial).
  2. Chaque ligne d'ingrédient est mise à l'échelle pour les `servings` du créneau via `RecipeScaler`, puis sommée par clé composite `(ingredientId, unit)` ; le total cumulé est ré-arrondi via `RecipeScaler::round()`.
  3. Séparation stock / achats : tout article présent dans `UserPantry` **ou** marqué `isPantryStaple === true` est placé dans `inStock` (*Déjà en stock*) ; les autres sont regroupés par rayon dans l'ordre exact de l'enum `IngredientAisle` (`PRODUCE`, `GROCERY`, `FRESH`, `PROTEIN`, `PANTRY`), triés par nom, les rayons vides étant omis.
  4. **Transfert des achats cochés** : les cases cochées de la liste de courses (mémorisées par semaine dans le stockage navigateur) peuvent être transférées en un clic dans `UserPantry` (`PUT /api/me/pantry`, union avec le stock existant).

### 2.8. Icônes d'ingrédients, Médias, Back-office et Authentification
- **Icônes (`IngredientIconValidator.php`, `IngredientIconsExporter.php`, `IngredientIconsListener.php`, `ingredient-icon.ts`) :**
  - Emoji Unicode (≤ 16 caractères, sans `<`) ou `<svg…>…</svg>` XML valide (≤ 20 000 octets, `LIBXML_NONET`), rejetant `<script>`, `on*=`, `javascript:`, `<foreignObject>` et toute ressource externe `http(s):` / `//` / `data:`. Double sanitisation défensive avant injection DOM côté TS. Repli universel : `🥘`.
  - Écriture atomique (`tmp` + `rename`) de `public/data/ingredients-icons.json` à l'import et à chaque modification Doctrine sur `Ingredient`.
- **Médias (`MediaPath.php`, `PublicUrlGenerator.php`, `RecipeImageUploader.php`) :**
  - Stockage en base en chemin relatif à `public/` sans slash initial (`images/recipes/…`, `uploads/recipes/…`, `uploads/avatars/…`). Upload image recette : JPEG, PNG, WebP ou AVIF ≤ 5 Mo ; avatar : JPEG, PNG ou WebP ≤ 2 Mo.
- **Back-office (`IngredientAdmin.php`, `RecipeWriter.php`) :**
  - Suppression d'un ingrédient utilisé dans ≥ 1 recette bloquée en **409** (`ingredient_in_use`).
  - Publication (`PUBLISHED`) d'une recette refusée en **422** si elle n'a pas au moins **1 ingrédient et 1 étape**.
  - Génération automatique du slug depuis le titre, avec suffixe numérique incrémental (`-2`, `-3`…) sur les recettes en cas de collision (notamment lors d'une duplication).
- **Authentification & sécurité des comptes (`AuthService.php`, `UserRequestManager.php`, `PasswordPolicy.php`) :**
  - Mot de passe : ≥ 8 caractères, au moins 1 minuscule, 1 majuscule et 1 chiffre.
  - Inscription : compte inactif tant que l'e-mail n'est pas vérifié (lien valable 72 h) ; si l'e-mail de vérification échoue à l'envoi, l'inscription est annulée (rollback de l'utilisateur créé).
  - Connexion en 2 étapes obligatoire : validation du mot de passe (avec hash factice anti-timing si l'e-mail n'existe pas) → envoi synchrone d'un code OTP à 6 chiffres valable **5 min**, **5 tentatives max** (verrouillage au 5e échec), renvoi autorisé après **30 s**.
  - Jetons et codes stockés uniquement sous forme de **HMAC-SHA256** (`hash_hmac('sha256', ..., kernel.secret)`), avec invalidation automatique des demandes précédentes du même type.

---

## 3. Matrice de parité (Source → Cible)

| # | Fonctionnalité / Brique | Emplacement source (`sf-react-p08-kookly-app`) | Emplacement cible (`sf-p07-kookly-app`) | Traitement | Statut |
| --- | --- | --- | --- | --- | --- |
| 1 | Chaîne de build TS & SCSS (esbuild + Sass + CDN DS, inspirée FinClair) | Vite (`vite-preset.ts`, `kookly_app`, `kookly_admin`) | `package.json`, `scripts/compile-ts.js`, `scripts/compile-scss.js`, `tsconfig.json`, `eslint.config.mjs`, `.stylelintrc.json` | **Réécriture** (modèle FinClair) | **Vérifié (Lot 1)** |
| 2 | Thème Indigo `#4F46E5` clair/sombre & bascule sans flash | `packages/kookly-front-core/styles/_kookly-tokens.scss`, `use-theme-mode.ts` | `assets/scss/abstracts/`, `assets/scss/_kookly-tokens.scss`, `assets/ts/theme_switcher.ts` | **Reprise & adaptation** (modèle FinClair) | **Vérifié (Lot 1)** |
| 3 | Entités métier (`User` + `username`, `Ingredient` + `dietaryFlags`, `Recipe`, `RecipeIngredient`, `UserPantry`, `UserRecipe`, `UserTag`, `MealPlanSlot`, `UserRequest`) | `api/src/Entity/*.php`, `api/src/Repository/*.php` | `src/Entity/*.php`, `src/Repository/*.php` | **Reprise & enrichissement** | **Vérifié (Lot 2)** |
| 4 | Enums métier + filtres invisibles `HALAL`/`KOSHER` & `IngredientFlag` | `api/src/Enum/*.php` (5 régimes) | `src/Enum/*.php` (`DietTag::isPublicBadge()`, `IngredientFlag`) + `assets/ts/domain/enums.ts` | **Reprise & enrichissement** | **Vérifié (Lot 2)** |
| 5 | Migrations Doctrine | `api/migrations/Version20261128004141.php` | `migrations/Version20261228103747.php` (générée par `make:migration`) | **Régénération** | **Vérifié (Lot 2)** |
| 6 | Données JSON (248 ingrédients + `dietaryFlags`, 600 recettes) & 600 images SVG | `data/kookly_*.json`, `api/public/images/recipes/*.svg` | `data/kookly_*.json`, `public/images/recipes/*.svg`, `public/data/ingredients-icons.json` | **Reprise & enrichissement** (`dietaryFlags`) | **Vérifié (Lot 2)** |
| 7 | Commandes d'import & Fixtures de démo | `api/src/Command/Import*Command.php`, `api/src/DataFixtures/AppFixtures.php` | `src/Command/Import*Command.php`, `src/DataFixtures/AppFixtures.php` | **Reprise & adaptation** (`dietaryFlags`, `username`) | **Vérifié (Lot 2)** |
| 8 | Commande création admin (`app:create-admin` / `core-php`) | `api/src/Service/Auth/AdminUserManager.php` | `src/Service/Auth/AdminUserManager.php`, `src/Command/CreateAdminCommand.php` | **Reprise & adaptation** | **Vérifié (Lot 3)** |
| 9 | Déduction des régimes + exclusions Halal/Casher | `api/src/Service/Recipe/RecipeDietResolver.php` | `src/Service/Recipe/RecipeDietResolver.php` & `assets/ts/domain/recipe-scaler.ts` | **Reprise & enrichissement** | **Vérifié (Lot 3)** |
| 10 | Mise à l'échelle des parts (parité PHP ↔ TS) | `RecipeScaler.php` ↔ `recipe-scaler.ts` (+ tests) | `src/Service/Recipe/RecipeScaler.php` ↔ `assets/ts/domain/recipe-scaler.ts` | **Reprise** | **Vérifié (Lot 3)** |
| 11 | Catalogue, Shuffle & exclusion serveur `excludedIngredientIds` | `api/src/Service/Recipe/RecipeCatalog.php` | `src/Service/Recipe/RecipeCatalog.php` (+ recherche publique SEO) | **Reprise & enrichissement** | **Vérifié (Lot 3)** |
| 12 | Matching Frigo & Placards (PHP + TS) | `packages/kookly-front-core/src/domain/pantry-matcher.ts` | `src/Service/Recipe/PantryMatcher.php` & `assets/ts/domain/pantry-matcher.ts` | **Reprise TS + création miroir PHP** (`/api/recipes/match`) | **Vérifié (Lot 3)** |
| 13 | Carnet personnel & pastilles Finder | `NotebookManager.php`, `AccountManager.php` | `src/Service/Notebook/NotebookManager.php`, `src/Service/Account/AccountManager.php` | **Reprise** | **Vérifié (Lot 3)** |
| 14 | Planning ISO & report des restes | `IsoWeek.php`, `MealPlanner.php`, `week.ts` | `src/Service/MealPlan/{IsoWeek,MealPlanner}.php`, `assets/ts/domain/week.ts` | **Reprise** | **Vérifié (Lot 3)** |
| 15 | Agrégateur liste de courses par rayon (parité PHP ↔ TS) | `ShoppingListBuilder.php` ↔ `shopping-aggregator.ts` | `src/Service/MealPlan/ShoppingListBuilder.php` ↔ `assets/ts/domain/shopping-aggregator.ts` | **Reprise** | **Vérifié (Lot 3)** |
| 16 | Dictionnaire d'icônes, validation SVG & helper Twig `ingredient_icon()` | `IngredientIconValidator.php`, `IngredientIconsExporter.php`, `IngredientIconsListener.php`, `ingredient-icon.ts` | `src/Service/Ingredient/*`, `src/EventListener/IngredientIconsListener.php`, `src/Twig/KooklyExtension.php`, `assets/ts/domain/ingredient-icon.ts` | **Reprise + création extension Twig** | **Vérifié (Lot 3)** |
| 17 | Gestion des médias (`MediaPath`, `PublicUrlGenerator`) & uploads | `api/src/Media/*`, `RecipeImageUploader.php` | `src/Media/*`, `src/Service/Admin/RecipeImageUploader.php` | **Reprise** | **Vérifié (Lot 3)** |
| 18 | E-mails transactionnels `core-php` (vérification, confirmation, OTP suppression, reset MDP, changement e-mail) | `api/src/Mailer/**`, `api/templates/emails/auth/*.html.twig` | `src/Mailer/**`, `templates/emails/auth/*.html.twig` | **Reprise** (URLs internes via `UrlGeneratorInterface`) | **Vérifié (Lot 4)** |
| 19 | Authentification session Symfony (`form_login` : username ou e-mail + mot de passe, vérification e-mail, sans 2FA ni JWT) | `AuthController.php`, `AuthService.php`, `LoginPage.tsx`, `AccountPages.tsx`, `PasswordPages.tsx` | `config/packages/security.yaml`, `src/Controller/Auth/*`, `src/Security/UserChecker.php`, `src/Service/Auth/*`, `templates/auth/*.html.twig` (`noindex`) | **Réécriture en SSR / Session Symfony + CSRF** (validé sans 2FA connexion) | **Vérifié (Lot 4)** |
| 20 | Zone publique SEO (`/`, `/recettes`, `/recettes/categorie/{category}`, `/recettes/{slug}`, `/sitemap.xml`) | *Inexistante (tout `kookly_app` exigeait une connexion)* | `src/Controller/Public/*`, `src/Service/Seo/JsonLdRecipeBuilder.php`, `templates/public/*.html.twig`, `assets/ts/features/recipe-show.ts`, `tests/Unit/JsonLdRecipeBuilderTest.php`, `tests/Functional/PublicSeoTest.php` | **Création (nouveau périmètre SEO)** | **Vérifié (Lot 5)** |
| 21 | Onboarding membre en 3 étapes (`/mon-espace/onboarding`) | `kookly_app/src/pages/OnboardingPage.tsx` | `src/Controller/App/OnboardingController.php`, `src/EventListener/OnboardingGateListener.php`, `templates/app/onboarding.html.twig`, `assets/ts/features/onboarding.ts` | **Réécriture Twig + TS** | **Vérifié (Lot 6)** |
| 22 | Espace membre : Frigo & Shuffle (`/mon-espace/frigo`) | `ExplorerPage.tsx` (`mode=fridge`), `IngredientPicker.tsx` | `src/Controller/App/PantryController.php`, `templates/app/pantry.html.twig`, `assets/ts/features/{fridge,ingredient-picker}.ts` | **Réécriture Twig + TS** | **Vérifié (Lot 6)** |
| 23 | Espace membre : Carnet & pastilles (`/mon-espace/carnet`) | `ExplorerPage.tsx` (`mode=notebook`), `CookedModal.tsx`, `TagManager.tsx` | `src/Controller/App/NotebookController.php`, `templates/app/notebook.html.twig`, `assets/ts/features/notebook.ts` | **Réécriture Twig + TS** | **Vérifié (Lot 6)** |
| 24 | Mode Cuisine plein écran (étapes, Wake Lock, raccourcis clavier, minuteur, ingrédients cochables) | `CookingMode.tsx`, `use-fullscreen-cooking.ts`, `use-kitchen-timer.ts` | `templates/public/recipe_show.html.twig`, `assets/ts/features/cooking-mode.ts`, `assets/ts/features/recipe-show.test.ts` | **Réécriture TS Vanilla** | **Vérifié (Lot 5)** |
| 25 | Espace membre : Planning, restes & liste de courses (`/mon-espace/planning`) | `PlanningPage.tsx`, `ShoppingList.tsx`, `RecipePickerModal.tsx`, `AddToPlanModal.tsx` | `src/Controller/App/MealPlanController.php`, `templates/app/meal_plan.html.twig`, `assets/ts/features/planning.ts` | **Réécriture Twig + TS** | **Vérifié (Lot 6)** |
| 26 | Espace membre : Préférences & compte (`/mon-espace/preferences`) | `ProfilePage.tsx`, `ProfileService.php`, `MeController.tsx` | `src/Controller/App/PreferencesController.php`, `src/Service/Account/ProfileService.php`, `templates/app/preferences.html.twig` | **Réécriture Twig + TS** | **Vérifié (Lot 6)** |
| 27 | Endpoints JSON internes `/api/*` (session + jeton CSRF + `core-ts` `fetchAPI`) | `RecipeController`, `MealPlanController`, `MeController`, `ApiExceptionListener`, `Presenter/*` | `src/Controller/Api/{MeApiController,RecipeApiController,MealPlanApiController,AdminApiController}.php`, `src/Presenter/*`, `src/EventListener/{ApiCsrfListener,ApiExceptionListener}.php`, `assets/ts/api/client.ts`, `tests/Functional/MemberAndApiTest.php` | **Adaptation (JWT → Session + CSRF)** | **Vérifié (Lot 6)** |
| 28 | Back-office `/admin/*` : Dashboard, CRUD Ingrédients (+ icônes & `dietaryFlags`), Éditeur Recettes | `kookly_admin/src/pages/*`, `AdminController.php`, `CatalogStats.php`, `IngredientAdmin.php`, `RecipeWriter.php` | `src/Controller/Admin/{DashboardController,IngredientAdminController,RecipeAdminController}.php`, `templates/admin/{dashboard,ingredients,recipes,recipe_editor}.html.twig`, `assets/ts/features/{admin-ingredients,admin-recipe}.ts`, `tests/Functional/AdminAndPrintTest.php` | **Réécriture Twig + TS** | **Vérifié (Lot 7)** |
| 29 | Impression Feuille de Frigo (A4 paysage) & Liste de courses (A4 portrait) | `PrintFridgePage.tsx`, `PrintShoppingPage.tsx`, `_print-fridge.scss` | `src/Controller/App/MealPlanPrintController.php`, `templates/app/{print_fridge,print_shopping}.html.twig`, `assets/scss/_print-fridge.scss`, `tests/Functional/AdminAndPrintTest.php` | **Réécriture Twig + TS + SCSS `@media print`** | **Vérifié (Lot 7)** |
| 30 | Authentification JWT stateless, `UserClientSession`, CORS | `lexik/jwt-authentication-bundle`, `nelmio/cors-bundle`, `api/src/Security/*`, `auth-store.ts` | — | **Abandon validé** | Abandonné |
| 31 | SSO cookieless inter-SPA (`SsoTicket`, `/api/sso/*`, `/sso/callback`, `kookly:sso:cleanup`) | `SsoController.php`, `SsoManager.php`, `SsoTicket.php`, `use-sso-*.ts`, `SsoTest.php` | — | **Abandon validé** | Abandonné |
| 32 | Encodage base64 des mots de passe & 2FA OTP à la connexion (`SecretDecoder`, `TWO_FACTOR_LOGIN`) | `api/src/Service/Auth/SecretDecoder.php`, `packages/kookly-front-core/src/auth/secret.ts` | Formulaire `form_login` Symfony (username ou e-mail + mot de passe) + CSRF | **Abandon validé** | Abandonné |

---

## 4. État des tests, du lint et du typecheck (exécutés sur copie temporaire)

Conformément aux règles du prompt :
- Une copie temporaire isolée a été créée hors du dépôt source et hors du dépôt cible, **en excluant strictement** `.env.local`, `*.local`, `vendor/`, `node_modules/`, `var/` et les fichiers compilés (`Robocopy : 0 fichier .local copié`).
- Les dépendances ont été réinstallées proprement (`composer install` et `npm ci`) dans la copie temporaire.
- Une paire de clés RSA temporaire a été générée via `openssl` dans la copie temporaire (afin de ne jamais lire la `JWT_PASSPHRASE` locale de `.env.local`), et PHPUnit a été exécuté sur une base MySQL temporaire dédiée `kookly_audit_tmp_test` (migrations + fixtures chargées).
- La base temporaire `kookly_audit_tmp_test` et le répertoire temporaire ont été **intégralement supprimés** à l'issue des vérifications. Le dépôt source `sf-react-p08-kookly-app` n'a subi aucune écriture.

| Vérification | Commande exécutée | Résultat | Détails relevés |
| --- | --- | --- | --- |
| Container Symfony | `php bin/console lint:container` | **SUCCÈS (0)** | Tous les services et injections de types sont valides. |
| Migrations & Fixtures | `doctrine:migrations:migrate` + `doctrine:fixtures:load` (`--env=test`) | **SUCCÈS (0)** | 1 migration (27 requêtes SQL), 248 ingrédients + 600 recettes publiées + 2 brouillons + 3 comptes démo chargés sans erreur. |
| Suite PHPUnit (API) | `php bin/phpunit` (PHP 8.4.12, PHPUnit 13.4.8) | **SUCCÈS — 52 / 52 tests** | **1 554 assertions** en `7,78 s` (unitaires : `RecipeScalerTest`, `IngredientIconValidatorTest`, `MediaPathTest` ; fonctionnels : `AuthTwoFactorTest`, `CatalogAndPlanningTest`, `SsoTest`). Zéro dépréciation, warning ou notice. |
| Typecheck TypeScript | `npm run typecheck` (`tsc --noEmit` / `tsc -b`) | **SUCCÈS (0)** | 0 erreur sur les 3 packages (`kookly-front-core`, `kookly_app`, `kookly_admin`). |
| Tests unitaires Front | `npm run test` (Vitest 4.1.12) | **SUCCÈS — 22 / 22 tests** | 2 fichiers (`domain.test.ts` : 15 tests, `ingredient-icon.test.ts` : 7 tests) en `2,41 s`. |
| Linter Front | `npm run lint` (ESLint 10) | **SUCCÈS (0)** | 0 erreur ni avertissement sur `kookly_app` et `kookly_admin`. |
| Build de production SPA | `npm run build` (`tsc -b && vite build`) | **SUCCÈS (0)** | `kookly_app` : **750 Ko JS** + 383 Ko CSS ; `kookly_admin` : **685 Ko JS** + 360 Ko CSS (avertissement Vite > 500 Ko). Le passage au monolithe Twig + esbuild + CDN DS réduira le JS client d'environ 90 %. |

> **Note technique relevée sous Windows :** `php bin/console lexik:jwt:generate-keypair` échoue sous Windows/Laragon si `OPENSSL_CONF` n'est pas défini dans l'environnement système (`error:80000003:system library`). Ce point de friction disparaît complètement dans le monolithe cible grâce à l'abandon de LexikJWT au profit de la session native Symfony.

---

## 5. Risques, fichiers de destination affectés, contradictions et questions ouvertes

### 5.1. État du dépôt destination (`sf-p07-kookly-app`) et fichiers à écraser / supprimer

Le dépôt destination est un squelette Symfony 8.1 neuf (aucun code métier dans `src/` ni dans `templates/`). Conformément à votre demande immédiate, `symfony/asset-mapper`, `symfony/stimulus-bundle`, `symfony/ux-turbo` et le dossier `assets/vendor/` ont déjà été retirés (`php bin/console lint:container` est **OK** sur la destination).

Lors de la **Phase 2**, les fichiers existants suivants du squelette destination devront être **modifiés / écrasés** (aucun autre fichier existant ne sera touché, et `.env.local` ne sera jamais lu ni modifié) :

1. `composer.json`, `composer.lock`, `symfony.lock`, `config/bundles.php` *(via `composer require` uniquement, conformément à `AGENTS.md`)*
2. `.env` et `.env.test` *(ajout avec valeurs factices de `DATABASE_URL` MySQL 8.4, `DEFAULT_URI`, `APP_NAME`, `LOGO_PATH`, `FAVICON_PATH`, `DESIGN_SYSTEM_URL`, `DEFAULT_EMAIL_SENDER`, `SUPPORT_EMAIL`, `LOCK_DSN`)*
3. `.gitignore` *(ajout de `/node_modules/`, `/public/css/`, `/public/js/`, `/public/uploads/`, `/logs/` sur le modèle FinClair)*
4. `phpunit.dist.xml` *(activation de l'extension `DAMA\DoctrineTestBundle\PHPUnit\PHPUnitExtension`)*
5. `config/services.yaml` *(paramètres `kookly.fixtures_dir`, `kookly.ingredient_icons_file`, `core_php.*`)*
6. `config/packages/security.yaml` *(provider `User`, firewall session stateful + 2FA e-mail, `access_control` `/mon-espace` `ROLE_USER` et `/admin` `ROLE_ADMIN`, hiérarchie `ROLE_ADMIN: [ROLE_USER]`, protection CSRF)*
7. `config/packages/twig.yaml` *(`form_themes: ['bootstrap_5_layout.html.twig']` et globales `APP_NAME`, `DEFAULT_URI`, `APP_LOGO`, `APP_FAVICON`, `DESIGN_SYSTEM_URL` sur le modèle FinClair)*
8. `config/packages/doctrine.yaml` *(vérification mapping & cache)*
9. `templates/base.html.twig` *(remplacement du squelette minimal par le layout Kookly inspiré de FinClair : `theme_switcher.js` bloquant, CDN `DESIGN_SYSTEM_URL`, `app.css`, blocs SEO `canonical` / OpenGraph / `robots` / `structured_data`, `main.js`)*

### 5.2. Risques identifiés (données, comptes existants, sécurité)

1. **Sécurité du parcours 2FA en session Symfony (point critique) :**
   - En remplaçant le challenge JWT stateless par une session Symfony, **la validation du mot de passe à l'étape 1 (`/login`) ne doit jamais authentifier l'utilisateur avec `ROLE_USER` dans le `TokenStorage` Symfony**. Sinon, un utilisateur ayant passé l'étape 1 pourrait accéder directement à `/mon-espace` ou `/admin` sans saisir le code OTP e-mail !
   - *Mitigation prévue (Lot 4) :* à l'étape 1, stocker uniquement le jeton `challenge` opaque en session (`_kookly_2fa_challenge`) sans créer de `SecurityToken` ; ce n'est qu'à la validation réussie du code à 6 chiffres sur `/login/verify` que `Security::login($user)` est appelé avec régénération de l'ID de session (`migrate(true)` anti session-fixation).
2. **Protection CSRF sur les endpoints JSON internes `/api/*` :**
   - Avec une session par cookie (`SameSite=Lax`, `HttpOnly`), tous les endpoints mutants (`POST`, `PUT`, `PATCH`, `DELETE` sous `/api/*`) deviennent sensibles au CSRF s'ils ne vérifient que la session.
   - *Mitigation prévue (Lots 4 & 6) :* injecter un jeton CSRF Symfony dans `<meta name="csrf-token">` (sur les pages authentifiées) et l'envoyer automatiquement dans un en-tête `X-CSRF-Token` via le wrapper `core-ts` (`createApiClient` / `fetchAPI`), vérifié systématiquement côté serveur sur toute requête mutante `/api/*`.
3. **Risque XSS via les icônes SVG inline (Twig SSR + DOM TS) :**
   - `ingredient_icon(slug, name)` en Twig insérera du balisage SVG non échappé (`is_safe: ['html']`).
   - *Mitigation prévue (Lot 3) :* conserver `IngredientIconValidator` à l'écriture ET appliquer une sanitisation défensive dans `IngredientIconExtension` avant rendu HTML (en plus de `sanitizeSvg` côté TS).
4. **Comptes et données existants :**
   - Les mots de passe existants utilisent le hasher `auto` de Symfony (`bcrypt` / `argon2id`) : 100 % compatibles.
   - Dans la source, `User` stocke `emailVerifiedAt` (`DATETIME NULL`) plutôt qu'un booléen `is_verified` (tout en exposant `User::isVerified(): bool`). Conserver `emailVerifiedAt` préserve l'horodatage de preuve de vérification tout en respectant l'API métier `isVerified()`.
5. **Poids du bundle JS avec `core-ts` (retour d'expérience FinClair `docs/assets.md`) :**
   - FinClair signale que `core-ts` embarque `marked` (~65 Ko non minifié) lorsqu'on importe son barrel racine si le tree-shaking n'élague pas les sous-modules inutilisés. Avec `splitting: true` dans `scripts/compile-ts.js` (comme dans FinClair), ce code partagé est isolé dans un chunk unique mis en cache et les pages publiques purement statiques restent ultra-légères.

### 5.3. Contradictions relevées et questions ouvertes (à trancher avant la Phase 2)

Conformément à la règle *« En cas de contradiction avec ce prompt ou avec le code source, signale-la au lieu de trancher »*, voici les **7 points d'arbitrage** relevés entre les spécifications cibles (`kookly-specifications.md`, `SKILL.md`), le modèle FinClair et le code/données sources :

1. **Catégorie `PASTRY` (*Pâtes & Boulangerie*) :**
   - *Contradiction :* `kookly-specifications.md` (§4) ne liste que 3 catégories (`STARTER`, `MAIN`, `DESSERT`), alors que le code source (`RecipeCategory.php`) et les fichiers JSON de données contiennent **24 recettes publiées** de catégorie `PASTRY` (sur 600).
   - *Question :* **Conserve-t-on la 4e catégorie `PASTRY`** (recommandé pour importer les 600 recettes et leurs 600 images SVG telles quelles), ou faut-il remapper les 24 recettes `PASTRY` vers `DESSERT` / `MAIN` ?

2. **Champ `RecipeIngredient.alternatives` :**
   - *Contradiction :* `kookly-specifications.md` (§4) ne mentionne pas `alternatives` sur `RecipeIngredient`, alors que le code source (`RecipeIngredient.php`, éditeur admin, fiche recette, mode cuisine) l'implémente et que **1 784 lignes d'ingrédients** dans les JSON de recettes l'utilisent (ex. *« colza ou tournesol »*).
   - *Question :* **Conserve-t-on la colonne `alternatives` (`?string`)** sur `RecipeIngredient` et dans l'interface ? *(Recommandé : oui.)*

3. **Volume réel des fichiers `data/` et `public/images/recipes/` :**
   - *Contradiction :* `kookly-specifications.md` (§3) évoque `kookly_ingredients_110.json` et `kookly_recipes_400.json`, alors que le dépôt source fournit `kookly_ingredients_110.json` (**248 ingrédients**) + `kookly_recipes_part1..4.json` (**600 recettes**) + **600 fichiers SVG** dans `api/public/images/recipes/*.svg`.
   - *Question :* **Confirmez-vous la reprise intégrale des 248 ingrédients, des 4 fichiers de 600 recettes et des 600 illustrations SVG ?**

4. **Qualification des `dietaryFlags` (`PORK`, `ALCOHOL`, `SHELLFISH`, `MEAT`, `DAIRY`) sur les 248 ingrédients pour Halal & Casher :**
   - *Écart :* `data/kookly_ingredients_110.json` ne contient pas encore la propriété `dietaryFlags`. Nous devrons l'ajouter aux 248 ingrédients (et à la modale d'édition `/admin/ingredients`).
   - *Question de validation métier sur 3 cas limites du référentiel :*
     - **Vinaigres & extraits** (`vinaigre-vin-rouge`, `vinaigre-de-cidre`, `vinaigre-balsamique`, `vinaigre-de-riz`, `extrait-vanille`) : seul le vin de cuisson (`vin-rouge-cuisine`, `vin-blanc-sec`) porte-t-il le flag `ALCOHOL`, ou souhaitez-vous aussi marquer `vinaigre-vin-rouge` / `extrait-vanille` ?
     - **Produits de la mer (`SHELLFISH`)** : `crevettes-decortiquees`, `noix-saint-jacques` et `sauce-huitre` portent `SHELLFISH` ; confirmez-vous que les poissons à écailles (saumon, thon, cabillaud, sardines, maquereaux, daurade, truite, anchois et `sauce-nuoc-mam` d'anchois) restent bien sans flag `SHELLFISH` ni `MEAT` (conformément à la cacherout : poissons = pareve) ?
     - **Viandes (`MEAT`)** : toutes les viandes de bœuf, veau, agneau, volailles (poulet, dinde, canard), les bouillons carnés (`bouillon-boeuf`, `bouillon-volaille`) et les charcuteries/porc portent `MEAT` (et le porc porte `['PORK', 'MEAT']`), tandis que `oeufs` reste sans flag `MEAT` ni `DAIRY` ?

5. **Chaîne d'assets FinClair (CDN `DESIGN_SYSTEM_URL` + thème clair/sombre par défaut) :**
   - *Alignement FinClair :* conformément à votre consigne (`docs/assets.md` et `docs/catalogue-ui.md`), nous chargerons `sf-p05-design-system` en **CDN via `DESIGN_SYSTEM_URL`** (`ds-icons.css`, `ds-ui-kit.css`, `js/main.js`), avec copie locale de `assets/scss/abstracts/`, scripts `scripts/compile-ts.js` (esbuild ESM + code splitting) et `scripts/compile-scss.js` (Dart Sass), et `theme_switcher.ts` bloquant dans `<head>`.
   - *Question :* FinClair force le thème **sombre (`dark`) par défaut**, tandis que les spécifications Kookly décrivent une identité **claire (`light`, fond `#F8FAFC` / cartes `#FFFFFF`, Indigo `#4F46E5`)** avec support du mode sombre. **Quel mode par défaut souhaitez-vous dans `theme_switcher.ts` pour Kookly : `light` (avec bascule `auto` / `light` / `dark`) ou `auto` ?**

6. **Périmètre Compte, Auth étendue et API JSON interne :**
   - Le code source comporte des fonctionnalités déjà opérationnelles et testées qui ne sont pas explicitement rappelées dans le tableau synthétique §7 de `kookly-specifications.md` :
     - **Auth :** mot de passe oublié (`/forgot-password`, `/reset-password`) et renvoi du code 2FA / du lien de vérification ;
     - **Profil utilisateur (`User` + `/mon-espace/preferences`) :** `firstname`, `lastname`, `avatar` (upload), `onboardingCompletedAt`, `emailVerifiedAt`, modification d'e-mail par lien, modification de mot de passe, suppression de compte confirmée par code OTP e-mail ;
     - **API JSON interne (`/api/*`) :** CRUD des pastilles colorées (`POST|PUT|DELETE /api/me/tags*`), référentiel d'auto-complétion (`GET /api/ingredients`), upload d'image recette admin (`POST /api/admin/media/recipe-image`), en complément des 12 routes `/api/*` listées dans `kookly-specifications.md` (dont `GET /api/recipes/match`).
   - *Question :* **Confirmez-vous la conservation de ces parcours existants (mot de passe oublié, profil complet, CRUD pastilles et upload image) ainsi que l'abandon de JWT, SSO, CORS et de l'encodage base64 des mots de passe ?**

7. **Impressions A4 (Feuille de Frigo + Liste de courses) & commande `app:create-admin` :**
   - *Impression :* la source propose **deux vues imprimables** complémentaires dans `_print-fridge.scss` : la **Feuille de Frigo A4 paysage** (planning de la semaine sur 1 page) et la **Liste de courses A4 portrait** (articles à acheter par rayon en 2 colonnes avec cases à cocher). Souhaitez-vous conserver ces deux vues d'impression sous `/mon-espace/planning/imprimer` et `/mon-espace/planning/courses/imprimer` ?
   - *Commande admin :* `SKILL.md` mentionne `php bin/console app:create-admin` tandis que `core-php` fournit `core-php:create-admin-user` (via `AdminUserManagerInterface`). Confirmez-vous l'ajout de l'alias `app:create-admin` sur cette commande (sans dupliquer la logique de `core-php`) ?

---

## 6. Plan de migration par lots (Phase 2)

Après chaque lot : exécution systématique de `php bin/console lint:container`, `php bin/console lint:twig templates`, `php bin/console lint:yaml config`, `php bin/phpunit`, `npm run typecheck`, `npm run test` (Vitest) et `npm run build`, correction immédiate de tout échec, et mise à jour de la matrice de parité (§3).

### Lot 1 — Socle Symfony, chaîne esbuild & Dart Sass (modèle FinClair)
- Installation via Flex (`composer require`) : `fagathe-dev/core-php`, `symfony/uid`, `symfony/clock`, `symfony/lock`, `symfony/rate-limiter`, et en `--dev` : `doctrine/doctrine-fixtures-bundle`, `dama/doctrine-test-bundle`, `phpstan/phpstan`, `phpstan/phpstan-symfony`, `phpstan/extension-installer`.
- Configuration `.env` / `.env.test` (valeurs factices), `config/services.yaml`, `config/packages/twig.yaml` (globales `APP_NAME`, `DEFAULT_URI`, `APP_LOGO`, `APP_FAVICON`, `DESIGN_SYSTEM_URL`, thème formulaire `bootstrap_5_layout.html.twig`), `phpunit.dist.xml`, `.gitignore`.
- Mise en place de la chaîne d'assets calquée sur **FinClair** :
  - `package.json` (`core-ts`, `esbuild`, `sass`, `concurrently`, `typescript`, `vitest`, `jsdom`, `eslint`, `stylelint`), `tsconfig.json`, `eslint.config.mjs`, `.stylelintrc.json` ;
  - `scripts/compile-ts.js` (esbuild ESM, `splitting: true`, `chunks/[name]-[hash]`, nettoyage des anciens builds) et `scripts/compile-scss.js` (Dart Sass, watch intelligent par graphe de dépendances) ;
  - copie intacte de `sf-p05-design-system/assets/scss/abstracts/` dans `assets/scss/abstracts/` ;
  - `assets/scss/themes/_kookly-tokens.scss` (thème Indigo `#4F46E5` clair/sombre, zéro BEM, préfixe `kk-`), `assets/scss/app.scss`, `assets/ts/theme_switcher.ts` et `assets/ts/main.ts` ;
  - `templates/base.html.twig` et layouts `templates/layouts/{app,auth,dashboard}.html.twig` repris et adaptés du design system.

### Lot 2 — Entités, migrations générées, données & fixtures
- Création des enums dans `src/Enum/` (`DietTag` avec `HALAL`, `KOSHER` et `isPublicBadge()`, `IngredientFlag`, `IngredientAisle`, `RecipeCategory`, `RecipePublishStatus`, `MeasurementUnit`, `NutritionalGoal`, `UserRecipeStatus`, `MealSlotType`, `UserRequestType`).
- Migration des 9 entités Doctrine dans `src/Entity/` et de leurs repositories dans `src/Repository/` (UUID v7, méthodes métier nommées, `Ingredient.dietaryFlags`).
- Génération de la migration Doctrine via `php bin/console make:migration` (**jamais écrite ni modifiée à la main**) et exécution `doctrine:migrations:migrate`.
- Copie et enrichissement de `data/kookly_ingredients_110.json` (ajout des `dietaryFlags` sur les 248 ingrédients), copie de `data/kookly_recipes_part1..4.json` (600 recettes), des 600 illustrations SVG dans `public/images/recipes/` et des assets graphiques Kookly (`logo-mark.svg`, `auth-bg.svg`, favicons).
- Implémentation de `IngredientIconValidator`, `IngredientIconsExporter`, `IngredientIconsListener`, des commandes `kookly:import:ingredients`, `kookly:import:recipes`, `kookly:import:catalog` et de `AppFixtures` (comptes de démo + données).

### Lot 3 — Services métier, parité PHP ↔ TypeScript et tests unitaires
- Services PHP (`final readonly class`, `ClockInterface`, `LoggerTrait`) :
  - `RecipeDietResolver` (intersection `compatibleDiets` + règles d'exclusion `HALAL` et `KOSHER` sur `dietaryFlags`) ;
  - `RecipeScaler`, `RecipeCatalog` (recherche publique + recherche membre avec `excludedIngredientIds`), `PantryMatcher` ;
  - `IsoWeek`, `MealPlanner`, `ShoppingListBuilder` ;
  - `NotebookManager`, `AccountManager`, `ProfileService`, `AdminUserManager` (+ commande/alias `app:create-admin`) ;
  - `MediaPath`, `PublicUrlGenerator`, `CatalogStats`, `IngredientAdmin`, `RecipeWriter`, `RecipeImageUploader` ;
  - Extension Twig `IngredientIconExtension` (`ingredient_icon(slug, name)` avec cache mémoire et sanitisation SVG) et helpers de formatage.
- Modules TypeScript purs dans `assets/ts/domain/` : `enums.ts`, `recipe-scaler.ts`, `pantry-matcher.ts`, `shopping-aggregator.ts`, `session-filters.ts`, `week.ts`, `ingredient-icon.ts`.
- Tests unitaires PHPUnit (couvrant `RecipeScaler`, `RecipeDietResolver` dont Halal/Casher/viande+lait, `ShoppingListBuilder`, `PantryMatcher`, `IngredientIconValidator`, `MediaPath`) et tests Vitest synchronisés (`*.test.ts`).

### Lot 4 — Authentification session Symfony, vérification e-mail et 2FA e-mail
- Services et handlers d'e-mails transactionnels `core-php` (`MailDispatcher`, 5 DTOs/Handlers, templates `templates/emails/auth/*.html.twig`, envoi synchrone).
- Sécurité Symfony stateful (`config/packages/security.yaml`), `rate_limiter.yaml` (`login`, `two_factor`, `public_mail`), `UserRequestManager` (HMAC-SHA256) et `PasswordPolicy`.
- Contrôleurs `src/Controller/Auth/` (`LoginController`, `TwoFactorController`, `RegisterController`, `VerifyEmailController`, `ResetPasswordController`) avec séparation stricte entre l'état pré-2FA en session et l'authentification effective `Security::login($user)`.
- Templates `templates/auth/*.html.twig` en `noindex, nofollow` (`layout-auth` du DS, bandeau illustré `auth-bg.svg`, accessibilité WCAG AA, messages français).
- Tests fonctionnels PHPUnit (`WebTestCase`) couvrant inscription, vérification e-mail, login + code 2FA (verrouillage 5 essais, délai 30 s, anti-contournement étape 1), mot de passe oublié, déconnexion et contrôle d'accès `ROLE_USER` / `ROLE_ADMIN`.

### Lot 5 — Pages publiques et SEO
- `JsonLdRecipeBuilder` (`src/Service/Seo/`) conforme à `schema.org/Recipe` (durées ISO 8601 `PT…M`, image en URL absolue, `recipeYield`, `recipeIngredient`, `recipeInstructions`, `nutrition.calories`, sans aucune mention Halal/Casher).
- Contrôleurs `src/Controller/Public/` :
  - `HomeController` (`GET /`) : mise en avant éditoriale, recherche rapide, catégories, recettes populaires ;
  - `CatalogueController` (`GET /recettes`, `GET /recettes/categorie/{category}`) : filtres par catégorie et par **régimes publics uniquement** (`DietTag::isPublicBadge()`), pagination SSR indexable ;
  - `RecipeShowController` (`GET /recettes/{slug}`) : fiche recette SSR complète (`<h1>` unique, `<link rel="canonical">`, OpenGraph, JSON-LD), sélecteur de parts interactif TS (`scaleIngredient`), Mode Cuisine plein écran accessible, et actions personnalisées (*Planifier*, *À tester*, *Comparer avec mon frigo*) en mode **teaser** invitant les visiteurs non connectés à se connecter / s'inscrire ;
  - `SitemapController` (`GET /sitemap.xml`) : pages publiques, catégories et recettes `PUBLISHED` avec `lastmod`.
- Tests fonctionnels SEO (balises `canonical`, OpenGraph, validité JSON-LD `schema.org/Recipe`, absence totale de badges Halal/Casher, absence de `noindex` en public, présence de `noindex, nofollow` ailleurs, `sitemap.xml`, 404 sur recette `DRAFT`).

### Lot 6 — Espace membre (`/mon-espace/*`) et API JSON interne (`/api/*`)
- Pages SSR `templates/app/*.html.twig` (`ROLE_USER`, `noindex, nofollow`, mobile-first ~390 px, cibles ≥ 44 px, redirection automatique vers `/mon-espace/onboarding` tant que l'onboarding n'est pas complété) :
  - `/mon-espace/onboarding` (3 étapes : régimes dont Halal/Casher + Profil Couple, objectif & parts, ingrédients bannis) ;
  - `/mon-espace/frigo` (sélecteur d'ingrédients en stock, matching temps réel, filtres de session + Mode Invités, Shuffle `ALL` / `COOKED`) ;
  - `/mon-espace/carnet` (*À tester* / *Déjà fait*, modale note 1–5 ★ & mémo, gestion et filtrage par pastilles colorées `UserTag`) ;
  - `/mon-espace/planning` (semainier Lun–Dim + Gâteaux, report des restes, liste de courses par rayon déduite du frigo, transfert des achats cochés vers le frigo) ;
  - `/mon-espace/preferences` (préférences alimentaires dont Halal/Casher et ingrédients bannis, pastilles, profil, sécurité du compte) ;
  - Mode Cuisine plein écran (`assets/ts/features/cooking-mode.ts` : Fullscreen API, Screen Wake Lock, navigation clavier, minuteur `5/10/15/20 min` ou durée de l'étape, ingrédients cochables).
- Contrôleurs JSON `src/Controller/Api/*` + `src/Presenter/*` + `ApiExceptionListener` protégés par **session Symfony + jeton CSRF (`X-CSRF-Token`)** et consommés exclusivement via `core-ts` (`fetchAPI`) dans `assets/ts/api/` :
  - `PATCH /api/me/preferences`, `PUT /api/me/pantry`, `POST|PUT|DELETE /api/me/tags*` ;
  - `GET /api/ingredients`, `GET /api/recipes/match`, `GET /api/recipes/shuffle`, `POST /api/recipes/{id}/bookmark`, `POST /api/recipes/{id}/cook`, `PUT /api/recipes/{id}/tags` ;
  - `GET /api/meal-plan`, `POST /api/meal-plan/slots`, `POST /api/meal-plan/slots/{id}/duplicate-leftover`, `DELETE /api/meal-plan/slots/{id}`, `GET /api/meal-plan/shopping-list`.
- Tests fonctionnels PHPUnit couvrant chaque endpoint `/api/*` (y compris le rejet sans CSRF ou non connecté, l'application systématique de `excludedIngredientIds` et les exclusions Halal/Casher) et chaque écran `/mon-espace/*`.

### Lot 7 — Back-office (`/admin/*`) et impression A4
- Contrôleurs `src/Controller/Admin/` (`ROLE_ADMIN`, `noindex, nofollow`, `layout-dashboard` de `sf-p05-design-system`) :
  - `DashboardController` (`GET /admin`) : indicateurs catalogue (`PUBLISHED` / `DRAFT`), répartition par catégorie, couverture par régime, top 10 ingrédients ;
  - `IngredientAdminController` (`GET|POST /admin/ingredients*`) : table filtrable/paginée, création/édition avec `compatibleDiets`, `dietaryFlags` (`PORK`, `ALCOHOL`, `SHELLFISH`, `MEAT`, `DAIRY`) et éditeur d'icône emoji/SVG avec aperçu temps réel + régénération automatique de `public/data/ingredients-icons.json`, suppression protégée (409 si utilisé) ;
  - `RecipeAdminController` (`GET|POST /admin/recettes*` + upload image) : liste filtrable (statut, catégorie, difficulté), bascule rapide `DRAFT` / `PUBLISHED`, duplication, éditeur 2 colonnes avec composition dynamique, aperçu temps réel des régimes publics déduits et préparation ordonnée avec minuteur.
- Pages d'impression (`window.print()` + `assets/scss/components/_print-fridge.scss`) :
  - Feuille de Frigo A4 paysage (`/mon-espace/planning/imprimer?week=YYYY-Www`) ;
  - Liste de courses A4 portrait (`/mon-espace/planning/courses/imprimer?week=YYYY-Www`).
- Tests fonctionnels PHPUnit du back-office, des gardes d'accès `ROLE_ADMIN`, de la régénération du dictionnaire d'icônes et des vues d'impression ; recette finale complète de la matrice de parité.
