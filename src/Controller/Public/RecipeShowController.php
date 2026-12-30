<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\User;
use App\Media\PublicUrlGenerator;
use App\Repository\RecipeRepository;
use App\Repository\UserPantryRepository;
use App\Repository\UserRecipeRepository;
use App\Repository\UserTagRepository;
use App\Service\Recipe\RecipeCatalog;
use App\Service\Recipe\RecipeDietResolver;
use App\Service\Seo\EditorialContentProvider;
use App\Service\Seo\JsonLdRecipeBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class RecipeShowController extends AbstractController
{
    #[Route('/recettes/{slug}', name: 'public_recipe_show', methods: ['GET'], priority: -10)]
    public function show(
        string $slug,
        RecipeRepository $recipes,
        RecipeCatalog $catalog,
        RecipeDietResolver $diets,
        JsonLdRecipeBuilder $jsonLd,
        EditorialContentProvider $editorial,
        PublicUrlGenerator $publicUrls,
        UserRecipeRepository $notebookRepo,
        UserPantryRepository $pantryRepo,
        UserTagRepository $tagRepo,
    ): Response {
        $recipe = $recipes->findPublishedBySlugWithIngredients($slug);
        if (null === $recipe) {
            throw $this->createNotFoundException('Recette introuvable.');
        }

        $user = $this->getUser();
        $member = $user instanceof User ? $user : null;
        if (null !== $member && !$catalog->isVisibleTo($recipe, $member)) {
            throw $this->createNotFoundException('Cette recette contient un ingrédient exclu de vos préférences.');
        }

        $canonicalUrl = $this->generateUrl('public_recipe_show', ['slug' => $recipe->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL);
        $notebookEntry = null !== $member ? $notebookRepo->findOneFor($member, $recipe) : null;
        $pantryIds = null !== $member ? $pantryRepo->ingredientIdsFor($member) : [];
        $userTags = null !== $member ? $tagRepo->findForUser($member) : [];

        $relatedCandidates = $recipes->findRelatedPublished($recipe, 8);
        $relatedVisible = array_values(array_filter(
            $relatedCandidates,
            static fn ($candidate): bool => $catalog->isVisibleTo($candidate, $member),
        ));
        $relatedRecipes = \array_slice($relatedVisible, 0, 4);
        $relatedBadges = [];
        foreach ($relatedRecipes as $related) {
            $relatedBadges[$related->getId()->toRfc4122()] = $diets->publicBadgesForRecipe($related);
        }

        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Recettes', 'url' => $this->generateUrl('public_recipes', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            [
                'label' => $recipe->getCategory()->label(),
                'url' => $this->generateUrl('public_recipes_category', ['category' => $recipe->getCategory()->slug()], UrlGeneratorInterface::ABSOLUTE_URL),
            ],
            ['label' => $recipe->getTitle(), 'url' => $canonicalUrl],
        ];

        return $this->render('public/recipe_show.html.twig', [
            'recipe' => $recipe,
            'public_badges' => $diets->publicBadgesForRecipe($recipe),
            'canonical_url' => $canonicalUrl,
            'og_image_url' => $recipe->getImage($publicUrls->domain()),
            'json_ld' => $jsonLd->toJson($recipe, $canonicalUrl),
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $editorial->breadcrumbJsonLd($breadcrumbs),
            'related_recipes' => $relatedRecipes,
            'related_badges' => $relatedBadges,
            'related_guides' => \array_slice(array_values($editorial->guides()), 0, 2),
            'initial_servings' => $member?->getDefaultServings() ?? $recipe->getBaseServings(),
            'notebook_entry' => $notebookEntry,
            'pantry_ids' => $pantryIds,
            'user_tags' => $userTags,
        ]);
    }
}
