<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\User;
use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\RecipeCategory;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Repository\UserPantryRepository;
use App\Service\Recipe\PantryMatcher;
use App\Service\Recipe\RecipeCatalog;
use App\Service\Recipe\RecipeDietResolver;
use App\Service\Seo\EditorialContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Pages piliers SEO, sélections pré-filtrées & maillage interne :
 * - /ingredients et /ingredients/{slug}
 * - /regimes et /regimes/{slug} (vegan, sans-gluten, sans-lactose, sans-porc [halal], etc.)
 * - /recettes/selection/{slug} (faciles-et-rapides, pas-cher-anti-gaspi, dans-mon-placard)
 * - /guides et /guides/{slug}
 */
final class SeoHubController extends AbstractController
{
    private const PER_PAGE = 24;

    public function __construct(
        private readonly EditorialContentProvider $editorial,
        private readonly IngredientRepository $ingredients,
        private readonly RecipeRepository $recipes,
        private readonly RecipeCatalog $catalog,
        private readonly RecipeDietResolver $dietResolver,
        private readonly PantryMatcher $pantryMatcher,
        private readonly UserPantryRepository $userPantry,
    ) {
    }

    #[Route('/recettes/selection/{slug}', name: 'public_selection_show', methods: ['GET'])]
    public function selectionShow(string $slug, Request $request): Response
    {
        $selection = $this->editorial->findThematicSelection($slug);
        if (null === $selection) {
            throw $this->createNotFoundException('Sélection thématique introuvable.');
        }

        if ($slug !== $selection['slug']) {
            return $this->redirectToRoute('public_selection_show', ['slug' => $selection['slug']], Response::HTTP_MOVED_PERMANENTLY);
        }

        $allIngredients = $this->ingredients->findAllOrdered();
        $bySlug = [];
        foreach ($allIngredients as $ing) {
            $bySlug[$ing->getSlug()] = $ing;
        }

        $rawCategory = trim((string) $request->query->get('category', ''));
        $category = '' !== $rawCategory ? RecipeCategory::fromSlugOrValue($rawCategory) : null;
        $query = trim((string) $request->query->get('q', ''));
        $onlyEasy = $selection['onlyEasy'] || '1' === (string) $request->query->get('easy');
        $onlyBudget = $selection['onlyBudget'] || '1' === (string) $request->query->get('budget');
        $page = max(1, (int) $request->query->get('page', 1));

        $selectedSlugs = [];
        foreach ($request->query->all('ingredients') as $rawSlug) {
            $s = \is_string($rawSlug) ? mb_strtolower(trim($rawSlug)) : '';
            if ('' !== $s && isset($bySlug[$s])) {
                $selectedSlugs[$s] = $s;
            }
        }
        $selectedSlugs = array_values($selectedSlugs);

        $matchesById = [];
        if ($selection['pantryMode']) {
            $hasCustomSubmission = '1' === (string) $request->query->get('submitted') || [] !== $selectedSlugs;
            if (!$hasCustomSubmission) {
                $defaults = $this->resolveIngredientsByTerms($selection['defaultCupboardTerms']);
                $user = $this->getUser();
                if ($user instanceof User) {
                    foreach ($this->userPantry->findForUser($user) as $pantryItem) {
                        $defaults[] = $pantryItem->getIngredient();
                    }
                }
                $defaultSlugs = [];
                foreach ($defaults as $ing) {
                    $defaultSlugs[$ing->getSlug()] = $ing->getSlug();
                }
                $selectedSlugs = array_values($defaultSlugs);
            }

            $cupboardIds = [];
            foreach ($selectedSlugs as $s) {
                if (isset($bySlug[$s])) {
                    $cupboardIds[] = $bySlug[$s]->getId()->toRfc4122();
                }
            }

            $candidates = $this->catalog->searchPublic([], $category, null, '' !== $query ? $query : null, [], $onlyEasy, $onlyBudget);
            $scored = $this->pantryMatcher->sortByMatch($candidates, $cupboardIds);

            // En mode « Dans mon placard », on met en avant les recettes 100 % prêtes ou à 1-2 ingrédients frais près
            $nearReady = array_values(array_filter(
                $scored,
                static fn (array $row): bool => \count($row['match']['missing']) <= 2 && $row['recipe']->getDifficulty() <= 3,
            ));
            $effectiveRows = [] !== $nearReady ? $nearReady : $scored;

            $total = \count($effectiveRows);
            $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
            $page = min($page, $totalPages);
            $slice = \array_slice($effectiveRows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

            $pageItems = [];
            foreach ($slice as $row) {
                $recipe = $row['recipe'];
                $pageItems[] = $recipe;
                $matchesById[$recipe->getId()->toRfc4122()] = $row['match'];
            }
        } else {
            $allMatching = $this->catalog->searchPublic(
                [],
                $category,
                null,
                '' !== $query ? $query : null,
                $selectedSlugs,
                $onlyEasy,
                $onlyBudget,
            );
            $total = \count($allMatching);
            $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
            $page = min($page, $totalPages);
            $pageItems = \array_slice($allMatching, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        }

        $publicBadges = [];
        foreach ($pageItems as $recipe) {
            // Jamais de badge Halal ni Casher sur une carte recette
            $publicBadges[$recipe->getId()->toRfc4122()] = $this->dietResolver->publicBadgesForRecipe($recipe);
        }

        $paginationQuery = array_filter([
            'q' => '' !== $query ? $query : null,
            'category' => null !== $category ? $category->slug() : null,
            'ingredients' => [] !== $selectedSlugs ? $selectedSlugs : null,
            'submitted' => $selection['pantryMode'] && ('1' === (string) $request->query->get('submitted')) ? '1' : null,
            'easy' => !$selection['onlyEasy'] && $onlyEasy ? '1' : null,
            'budget' => !$selection['onlyBudget'] && $onlyBudget ? '1' : null,
        ], static fn (mixed $v): bool => null !== $v);

        $otherSelections = array_values(array_filter(
            $this->editorial->thematicSelections(),
            static fn (array $item): bool => $item['slug'] !== $selection['slug'],
        ));

        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Recettes', 'url' => $this->generateUrl('public_recipes', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => $selection['label'], 'url' => $this->generateUrl('public_selection_show', ['slug' => $selection['slug']], UrlGeneratorInterface::ABSOLUTE_URL)],
        ];

        return $this->render('public/selection_show.html.twig', [
            'selection' => $selection,
            'recipes' => $pageItems,
            'matches_by_id' => $matchesById,
            'public_badges' => $publicBadges,
            'total' => $total,
            'page' => $page,
            'total_pages' => $totalPages,
            'categories' => RecipeCategory::cases(),
            'current_category' => $category,
            'search_query' => $query,
            'only_easy' => $onlyEasy,
            'only_budget' => $onlyBudget,
            'all_ingredients' => $allIngredients,
            'selected_ingredients' => $selectedSlugs,
            'pagination_query' => $paginationQuery,
            'other_selections' => $otherSelections,
            'diet_hubs' => array_values($this->editorial->publicDietHubs()),
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
        ]);
    }

    #[Route('/ingredients', name: 'public_ingredients_index', methods: ['GET'])]
    public function ingredientsIndex(): Response
    {
        $allIngredients = $this->ingredients->findAllOrdered();
        $countsBySlug = $this->ingredients->countPublishedRecipesBySlug();

        $byAisle = [];
        foreach (IngredientAisle::cases() as $aisle) {
            $byAisle[$aisle->value] = [
                'aisle' => $aisle,
                'items' => [],
            ];
        }

        foreach ($allIngredients as $ingredient) {
            $count = $countsBySlug[$ingredient->getSlug()] ?? 0;
            $byAisle[$ingredient->getAisle()->value]['items'][] = [
                'ingredient' => $ingredient,
                'recipeCount' => $count,
            ];
        }

        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Ingrédients', 'url' => $this->generateUrl('public_ingredients_index', [], UrlGeneratorInterface::ABSOLUTE_URL)],
        ];

        return $this->render('public/ingredients_index.html.twig', [
            'all_ingredients' => $allIngredients,
            'aisle_groups' => array_values($byAisle),
            'popular_ingredients' => $this->ingredients->findPopularInPublishedRecipes(12),
            'guides' => array_values($this->editorial->guides()),
            'diet_hubs' => array_values($this->editorial->publicDietHubs()),
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
        ]);
    }

    #[Route('/ingredients/{slug}', name: 'public_ingredient_show', methods: ['GET'])]
    public function ingredientShow(string $slug, Request $request): Response
    {
        $ingredient = $this->ingredients->findOneBySlug($slug);
        if (null === $ingredient) {
            throw $this->createNotFoundException('Ingrédient introuvable.');
        }

        if ($slug !== $ingredient->getSlug()) {
            return $this->redirectToRoute('public_ingredient_show', ['slug' => $ingredient->getSlug()], Response::HTTP_MOVED_PERMANENTLY);
        }

        $matchingRecipes = $this->recipes->findPublishedForIngredient($ingredient);
        $total = \count($matchingRecipes);
        $page = max(1, (int) $request->query->get('page', 1));
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);
        $pageItems = \array_slice($matchingRecipes, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        $publicBadges = [];
        foreach ($pageItems as $recipe) {
            $publicBadges[$recipe->getId()->toRfc4122()] = $this->dietResolver->publicBadgesForRecipe($recipe);
        }

        $editorialNote = $this->editorial->describeIngredient($ingredient, $total);
        $allGuides = $this->editorial->guides();
        $relatedGuides = [];
        foreach ($editorialNote['relatedGuideSlugs'] as $guideSlug) {
            if (isset($allGuides[$guideSlug])) {
                $relatedGuides[] = $allGuides[$guideSlug];
            }
        }

        $siblings = $this->ingredients->findSiblingsInAisle($ingredient, 10);

        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Ingrédients', 'url' => $this->generateUrl('public_ingredients_index', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => $ingredient->getName(), 'url' => $this->generateUrl('public_ingredient_show', ['slug' => $ingredient->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL)],
        ];

        return $this->render('public/ingredient_show.html.twig', [
            'ingredient' => $ingredient,
            'editorial' => $editorialNote,
            'recipes' => $pageItems,
            'public_badges' => $publicBadges,
            'total' => $total,
            'page' => $page,
            'total_pages' => $totalPages,
            'siblings' => $siblings,
            'related_guides' => $relatedGuides,
            'categories' => RecipeCategory::cases(),
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
        ]);
    }

    #[Route('/regimes', name: 'public_diets_index', methods: ['GET'])]
    public function dietsIndex(): Response
    {
        $hubs = $this->editorial->publicDietHubs();
        $enrichedHubs = [];
        foreach ($hubs as $hub) {
            $diets = null !== $hub['dietTag'] ? [$hub['dietTag']] : [];
            $weightLoss = $hub['weightLoss'] ? true : null;
            $allowHalal = (bool) ($hub['allowHalalPreFilter'] ?? false);
            $count = \count($this->catalog->searchPublic($diets, null, $weightLoss, null, [], false, false, $allowHalal));
            $enrichedHubs[] = [
                'hub' => $hub,
                'recipeCount' => $count,
            ];
        }

        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Régimes & pré-filtres', 'url' => $this->generateUrl('public_diets_index', [], UrlGeneratorInterface::ABSOLUTE_URL)],
        ];

        return $this->render('public/diets_index.html.twig', [
            'diet_cards' => $enrichedHubs,
            'thematic_selections' => array_values($this->editorial->thematicSelections()),
            'guides' => array_values($this->editorial->guides()),
            'popular_ingredients' => $this->ingredients->findPopularInPublishedRecipes(10),
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
        ]);
    }

    #[Route('/regimes/{slug}', name: 'public_diet_show', methods: ['GET'])]
    public function dietShow(string $slug, Request $request): Response
    {
        // Redirection canonique 301 de /regimes/halal vers la page pré-filtrée /regimes/sans-porc
        if ('halal' === mb_strtolower(trim($slug))) {
            return $this->redirectToRoute(
                'public_diet_show',
                ['slug' => EditorialContentProvider::PORK_FREE_DIET_SLUG],
                Response::HTTP_MOVED_PERMANENTLY,
            );
        }

        $hub = $this->editorial->findPublicDietHub($slug);
        $allowHalal = null !== $hub && (bool) ($hub['allowHalalPreFilter'] ?? false);
        if (null === $hub || (null !== $hub['dietTag'] && !$hub['dietTag']->isPublicBadge() && !$allowHalal)) {
            throw $this->createNotFoundException('Dossier nutritionnel introuvable.');
        }

        $rawCategory = trim((string) $request->query->get('category', ''));
        $category = '' !== $rawCategory ? RecipeCategory::fromSlugOrValue($rawCategory) : null;
        $query = trim((string) $request->query->get('q', ''));
        $onlyEasy = '1' === (string) $request->query->get('easy');

        $diets = null !== $hub['dietTag'] ? [$hub['dietTag']] : [];
        $weightLoss = $hub['weightLoss'] ? true : null;
        $allMatching = $this->catalog->searchPublic(
            $diets,
            $category,
            $weightLoss,
            '' !== $query ? $query : null,
            [],
            $onlyEasy,
            false,
            $allowHalal,
        );

        $total = \count($allMatching);
        $page = max(1, (int) $request->query->get('page', 1));
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);
        $pageItems = \array_slice($allMatching, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        $publicBadges = [];
        foreach ($pageItems as $recipe) {
            // Règle absolue (SKILL.md) : jamais de badge Halal ou Casher sur les cartes recettes
            $publicBadges[$recipe->getId()->toRfc4122()] = $this->dietResolver->publicBadgesForRecipe($recipe);
        }

        $stapleIngredients = $this->resolveIngredientsByTerms($hub['stapleSearchTerms']);
        $allGuides = $this->editorial->guides();
        $relatedGuides = [];
        foreach ($hub['relatedGuideSlugs'] as $gSlug) {
            if (isset($allGuides[$gSlug])) {
                $relatedGuides[] = $allGuides[$gSlug];
            }
        }

        $otherHubs = array_values(array_filter(
            $this->editorial->publicDietHubs(),
            static fn (array $item): bool => $item['slug'] !== $hub['slug'],
        ));

        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Régimes & pré-filtres', 'url' => $this->generateUrl('public_diets_index', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => $hub['label'], 'url' => $this->generateUrl('public_diet_show', ['slug' => $hub['slug']], UrlGeneratorInterface::ABSOLUTE_URL)],
        ];

        $catalogueFilterParams = null !== $hub['dietTag'] && $hub['dietTag']->isPublicBadge()
            ? ['diets' => [$hub['dietTag']->value]]
            : ($hub['weightLoss'] ? ['light' => '1'] : []);

        $paginationQuery = array_filter([
            'q' => '' !== $query ? $query : null,
            'category' => null !== $category ? $category->slug() : null,
            'easy' => $onlyEasy ? '1' : null,
        ], static fn (mixed $v): bool => null !== $v);

        return $this->render('public/diet_show.html.twig', [
            'hub' => $hub,
            'recipes' => $pageItems,
            'public_badges' => $publicBadges,
            'total' => $total,
            'page' => $page,
            'total_pages' => $totalPages,
            'current_category' => $category,
            'search_query' => $query,
            'only_easy' => $onlyEasy,
            'pagination_query' => $paginationQuery,
            'staple_ingredients' => $stapleIngredients,
            'related_guides' => $relatedGuides,
            'other_hubs' => $otherHubs,
            'thematic_selections' => array_values($this->editorial->thematicSelections()),
            'categories' => RecipeCategory::cases(),
            'catalogue_filter_params' => $catalogueFilterParams,
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
            'faq_json_ld' => $this->editorial->faqJsonLd($hub['faq']),
        ]);
    }

    #[Route('/guides', name: 'public_guides_index', methods: ['GET'])]
    public function guidesIndex(): Response
    {
        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Guides cuisine', 'url' => $this->generateUrl('public_guides_index', [], UrlGeneratorInterface::ABSOLUTE_URL)],
        ];

        return $this->render('public/guides_index.html.twig', [
            'guides' => array_values($this->editorial->guides()),
            'diet_hubs' => array_values($this->editorial->publicDietHubs()),
            'popular_ingredients' => $this->ingredients->findPopularInPublishedRecipes(10),
            'categories' => RecipeCategory::cases(),
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
        ]);
    }

    #[Route('/guides/{slug}', name: 'public_guide_show', methods: ['GET'])]
    public function guideShow(string $slug): Response
    {
        $guide = $this->editorial->findGuide($slug);
        if (null === $guide) {
            throw $this->createNotFoundException('Guide pratique introuvable.');
        }

        $primaryCategory = isset($guide['categorySlugs'][0])
            ? RecipeCategory::fromSlugOrValue($guide['categorySlugs'][0])
            : null;
        $featuredRecipes = \array_slice(
            $this->catalog->searchPublic([], $primaryCategory),
            0,
            4,
        );

        $publicBadges = [];
        foreach ($featuredRecipes as $recipe) {
            $publicBadges[$recipe->getId()->toRfc4122()] = $this->dietResolver->publicBadgesForRecipe($recipe);
        }

        $linkedIngredients = $this->resolveIngredientsByTerms($guide['ingredientSearchTerms']);

        $allDietHubs = $this->editorial->publicDietHubs();
        $linkedDietHubs = [];
        foreach ($guide['dietSlugs'] as $dSlug) {
            if (isset($allDietHubs[$dSlug])) {
                $linkedDietHubs[] = $allDietHubs[$dSlug];
            }
        }

        $linkedCategories = [];
        foreach ($guide['categorySlugs'] as $cSlug) {
            $cat = RecipeCategory::fromSlugOrValue($cSlug);
            if (null !== $cat) {
                $linkedCategories[] = $cat;
            }
        }

        $otherGuides = array_values(array_filter(
            $this->editorial->guides(),
            static fn (array $item): bool => $item['slug'] !== $guide['slug'],
        ));

        $canonicalUrl = $this->generateUrl('public_guide_show', ['slug' => $guide['slug']], UrlGeneratorInterface::ABSOLUTE_URL);
        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Guides cuisine', 'url' => $this->generateUrl('public_guides_index', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => $guide['shortTitle'], 'url' => $canonicalUrl],
        ];

        return $this->render('public/guide_show.html.twig', [
            'guide' => $guide,
            'canonical_url' => $canonicalUrl,
            'featured_recipes' => $featuredRecipes,
            'public_badges' => $publicBadges,
            'linked_ingredients' => $linkedIngredients,
            'linked_diet_hubs' => $linkedDietHubs,
            'linked_categories' => $linkedCategories,
            'other_guides' => $otherGuides,
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
            'article_json_ld' => $this->editorial->articleJsonLd($guide, $canonicalUrl),
        ]);
    }

    /**
     * Résout des ingrédients existants à partir d'une liste de préfixes de slugs.
     *
     * @param list<string> $terms
     *
     * @return list<\App\Entity\Ingredient>
     */
    private function resolveIngredientsByTerms(array $terms): array
    {
        $all = $this->ingredients->findAllOrdered();
        $found = [];

        foreach ($terms as $term) {
            foreach ($all as $ingredient) {
                $id = $ingredient->getId()->toRfc4122();
                if (isset($found[$id])) {
                    continue;
                }
                if ($ingredient->getSlug() === $term || str_starts_with($ingredient->getSlug(), $term)) {
                    $found[$id] = $ingredient;
                    break;
                }
            }
        }

        return array_values($found);
    }
}
