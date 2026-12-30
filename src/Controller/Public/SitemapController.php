<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Enum\RecipeCategory;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Service\Seo\EditorialContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SitemapController extends AbstractController
{
    #[Route('/sitemap.xml', name: 'public_sitemap', methods: ['GET'])]
    public function index(
        RecipeRepository $recipes,
        IngredientRepository $ingredients,
        EditorialContentProvider $editorial,
    ): Response {
        $published = $recipes->findPublishedOrderedByUpdatedDesc();
        $latestUpdate = $published[0] ?? null;
        $lastModGlobal = $latestUpdate?->getUpdatedAt()->format('Y-m-d');

        $urls = [
            [
                'loc' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ],
            [
                'loc' => $this->generateUrl('public_recipes', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ],
            [
                'loc' => $this->generateUrl('public_ingredients_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ],
            [
                'loc' => $this->generateUrl('public_diets_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ],
            [
                'loc' => $this->generateUrl('public_guides_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ],
        ];

        foreach (RecipeCategory::cases() as $category) {
            $urls[] = [
                'loc' => $this->generateUrl('public_recipes_category', ['category' => $category->slug()], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ];
        }

        foreach ($editorial->publicDietHubs() as $hub) {
            $urls[] = [
                'loc' => $this->generateUrl('public_diet_show', ['slug' => $hub['slug']], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ];
        }

        foreach ($editorial->thematicSelections() as $selection) {
            $urls[] = [
                'loc' => $this->generateUrl('public_selection_show', ['slug' => $selection['slug']], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ];
        }

        foreach ($editorial->guides() as $guide) {
            $urls[] = [
                'loc' => $this->generateUrl('public_guide_show', ['slug' => $guide['slug']], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ];
        }

        $usedIngredientSlugs = array_keys($ingredients->countPublishedRecipesBySlug());
        sort($usedIngredientSlugs);
        foreach ($usedIngredientSlugs as $ingredientSlug) {
            $urls[] = [
                'loc' => $this->generateUrl('public_ingredient_show', ['slug' => $ingredientSlug], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $lastModGlobal,
            ];
        }

        foreach ($published as $recipe) {
            $urls[] = [
                'loc' => $this->generateUrl('public_recipe_show', ['slug' => $recipe->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $recipe->getUpdatedAt()->format('Y-m-d'),
            ];
        }

        $response = $this->render('public/sitemap.xml.twig', ['urls' => $urls]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return $response;
    }
}
