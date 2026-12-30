---
name: kookly
description: Conventions, architecture et règles métier du monolithe Symfony Kookly (recettes SEO en Twig SSR, espace membre connecté avec frigo anti-gaspi, filtres alimentaires dont Halal/Casher invisibles, carnet personnel, planning hebdomadaire, liste de courses et back-office admin). À utiliser pour toute création, modification, revue ou test de code dans ce dépôt.
---

# Kookly — Guide de l’agent

Monolithe **PHP 8.4 / Symfony 8.1** : catalogue public optimisé SEO, espace membre (`ROLE_USER`) et back-office `/admin` (`ROLE_ADMIN`).

**Lire `kookly-specifications.md` avant d’écrire du code** (modèle de données, routes, règles métier).

## Interdits absolus

- Lire, afficher ou modifier `.env.local` (ajouter les nouvelles variables dans `.env` avec une valeur factice).
- Ajouter une dépendance qui double `core-php`, `core-ts` ou `sf-p05-design-system`.
- Afficher un badge « Halal » ou « Casher » sur une recette.
- Arrêter un processus qui n’appartient pas à ce dépôt.

## Stack

- **Backend :** PHP 8.4, Symfony 8.1, Doctrine ORM, MySQL 8.4 (Laragon), `core-php`.
- **Frontend :** Twig SSR, Vanilla TypeScript (`strict`, **esbuild**), `core-ts`, Dart Sass (`sf-p05-design-system`, thème Indigo). **Pas de React, de Symfony UX, de Turbo, de Stimulus, d’AssetMapper ni de Webpack Encore.** Bundling uniquement par esbuild et Dart Sass.
- **Auth :** session Symfony native et 2FA par e-mail. **Pas de JWT, de SSO ni de CORS.**

## Commandes

```bash
# Base de données et données
php bin/console doctrine:migrations:migrate
php bin/console doctrine:fixtures:load
php bin/console kookly:import:ingredients
php bin/console app:create-admin

# Vérifications backend
php bin/phpunit
php bin/console lint:container

# Assets (esbuild et Sass)
npm run dev
npm run typecheck
npm run test
npm run build
```

## Où mettre le code

| Besoin | Emplacement |
| --- | --- |
| Entité, repository, enum | `src/Entity/`, `src/Repository/`, `src/Enum/` |
| Logique métier | `src/Service/<Domaine>/` (`Recipe`, `MealPlan`, `Notebook`, `Account`, `Admin`, `Auth`, `Ingredient`, `Seo`) |
| DTO de requête | `src/Dto/<Domaine>/` (`final readonly`, `#[Assert\…]`) |
| Contrôleur public | `src/Controller/Public/` |
| Contrôleur membre | `src/Controller/App/` |
| Endpoint JSON interne | `src/Controller/Api/` et `src/Presenter/` |
| Back-office | `src/Controller/Admin/` |
| Extension Twig | `src/Twig/` |
| Calcul TS pur et tests | `assets/ts/domain/` (`*.test.ts`) |
| Interactions UI | `assets/ts/features/` |
| Styles et impression A4 | `assets/scss/` (`_kookly-tokens.scss`, `_print-fridge.scss`) |

## Règles PHP / Symfony

**Conventions**

- `declare(strict_types=1);`, identifiants **UUID v7**, `DateTimeImmutable`, heure via `Psr\Clock\ClockInterface`.
- Entités : propriétés privées, getters et **méthodes métier nommées** (`publish()`, `markCooked()`…), sans setters génériques.
- Services, DTOs et presenters : `final readonly class`. Contrôleurs minces.
- Migrations : toujours générées (`make:migration`), jamais éditées à la main.

**Métier**

- Régimes, Halal et Casher : jamais stockés sur `Recipe`, toujours déduits par `RecipeDietResolver`. `HALAL` et `KOSHER` sont des filtres invisibles (`DietTag::isPublicBadge() === false`).
- `User.excludedIngredientIds` est toujours appliqué côté serveur dans l’espace membre, même en Mode Invités.
- Fichiers publics : stocker le chemin relatif à `public/`, sans slash initial (`MediaPath::normalize()`), et reconstruire l’URL via `PublicUrlGenerator`.

**Logs**

- `LoggerTrait` de `core-php`. Jamais de mot de passe, de code 2FA ni d’e-mail dans un log.

## Parité PHP ↔ TypeScript

Ces paires et leurs tests restent strictement synchronisés :

| PHP | TypeScript |
| --- | --- |
| `RecipeScaler` | `scaleIngredient` |
| `ShoppingListBuilder` | `buildShoppingList` |

Mise à l’échelle : arrondi à 0,5 sous 10, à l’entier au-delà, jamais 0, quantité fixe si `isScalable === false`.

## Règles SEO, Twig et front

**SEO**

- `templates/public/` : `<h1>` unique, `<link rel="canonical">`, balises OpenGraph.
- Fiche recette : JSON-LD `schema.org/Recipe` généré par `JsonLdRecipeBuilder`.
- `templates/auth/`, `templates/app/`, `templates/admin/` : `noindex, nofollow`.

**Interface**

- Mobile-first (~390 px), cibles tactiles ≥ 44 px.
- Classes de `sf-p05-design-system` et préfixe `kk-`. **Jamais de BEM.**
- Pas de couleurs en dur hors `_kookly-tokens.scss`.
- Code et identifiants en anglais, interface et e-mails en français.

**Icônes et appels AJAX**

- Icônes : `ingredient_icon(slug, name)` en Twig, `resolveIngredientIcon` en TS, sanitisation SVG obligatoire.
- Ne jamais éditer `public/data/ingredients-icons.json` à la main.
- Appels AJAX internes : uniquement via `core-ts` (`fetchAPI`), avec gestion d’erreur en français.
