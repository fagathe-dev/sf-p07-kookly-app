# Mission : auditer puis migrer l'application Kookly

Source (lecture seule) : /d/workspace/sf-react-p08-kookly-app/
Destination : /d/workspace/sf-p07-kookly-app

Réponds en français. Code et identifiants en anglais, interface et e-mails en français.

## Cible
Monolithe PHP 8.4 / Symfony 8.1, Doctrine ORM, MySQL 8.4.
- Rendu serveur Twig, TypeScript vanilla (strict) compilé par esbuild, Dart Sass.
- Interdits : React, Symfony UX, Turbo, Stimulus, AssetMapper, Webpack Encore, jQuery.
- Bibliothèques maison : core-php, core-ts, sf-p05-design-system (thème Indigo #4F46E5). Pas de dépendance qui les double. Pas de BEM, préfixe kk-.
- Authentification : session Symfony, vérification e-mail, 2FA par code e-mail. Pas de JWT, de SSO ni de CORS.
- Zone publique indexée (canonical, OpenGraph, JSON-LD schema.org/Recipe, sitemap.xml).
- Espace membre /mon-espace/* (ROLE_USER) et back-office /admin/* (ROLE_ADMIN) en noindex.
- Interactions sans rechargement : endpoints JSON /api/* (session + CSRF).

## Règles
- Ne modifie rien dans la source.
- Ne lis, n'affiche et ne copie jamais .env.local.
- Examine la destination avant d'écrire et signale-moi tout fichier à écraser.
- Ne copie pas vendor/, node_modules/ ni les fichiers compilés.
- N'arrête aucun processus étranger au projet.
- Si kookly-specifications.md ou un SKILL.md existe, lis-le. En cas de contradiction avec ce prompt ou avec le code source, signale-la au lieu de trancher.

## Phase 1 : audit (aucun code applicatif)
Écris docs/AUDIT.md dans la destination :
1. Inventaire : versions, dépendances, entités, migrations, routes, services, commandes, écrans et composants React, tests, fixtures, données et médias.
2. Règles métier relevées dans le code (parts, régimes, Halal/Casher, frigo, planning, liste de courses), avec le fichier d'origine.
3. Matrice de parité : fonctionnalité, emplacement source, emplacement cible, traitement (reprise, réécriture, abandon proposé).
4. État des tests et du typecheck, exécutés sur une copie temporaire.
5. Risques (données et comptes existants, sécurité) et questions ouvertes.
6. Plan de migration par lots.

Arrête-toi ensuite et attends ma validation.

## Phase 2 : migration par lots
1. Socle Symfony, esbuild, Sass.
2. Entités, migrations générées (jamais écrites à la main), données, fixtures.
3. Services métier et tests PHPUnit.
4. Authentification.
5. Pages publiques et SEO.
6. Espace membre et API JSON.
7. Back-office et impression.

Après chaque lot : exécute les tests, lint:container, le typecheck et le build disponibles, corrige les échecs, mets à jour la matrice de parité, résume ce qui reste.

Terminé quand chaque ligne de la matrice est vérifiée ou abandonnée avec mon accord.