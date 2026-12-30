<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Enum\DietTag;
use App\Enum\NutritionalGoal;
use App\Enum\RecipeCategory;
use App\Presenter\CatalogPresenter;
use App\Repository\IngredientRepository;
use App\Repository\UserPantryRepository;
use App\Service\Account\AccountManager;
use App\Service\Recipe\PantryMatcher;
use App\Service\Recipe\RecipeCatalog;
use App\Service\Recipe\RecipeDietResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mon-espace')]
#[IsGranted('ROLE_USER')]
final class PantryController extends AbstractController
{
    #[Route('/frigo', name: 'app_pantry', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        IngredientRepository $ingredients,
        UserPantryRepository $pantryRepo,
        AccountManager $account,
        RecipeCatalog $catalog,
        PantryMatcher $matcher,
        RecipeDietResolver $dietResolver,
        CatalogPresenter $presenter,
    ): Response {
        $user = $this->getUser();
        \assert($user instanceof User);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('submit', (string) $request->request->get('_csrf_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité expiré. Veuillez réessayer.');

                return $this->redirectToRoute('app_pantry');
            }

            $submittedIds = array_values(array_filter(
                array_map('strval', $request->request->all('ingredientIds')),
                static fn (string $id): bool => '' !== trim($id),
            ));
            $account->syncPantry($user, $submittedIds);
            $this->addFlash('success', 'Votre frigo et vos placards ont été mis à jour.');

            return $this->redirectToRoute('app_pantry');
        }

        $guestMode = '1' === (string) $request->query->get('guest', '0');
        $rawCategory = trim((string) $request->query->get('category', ''));
        $category = '' !== $rawCategory ? RecipeCategory::fromSlugOrValue($rawCategory) : null;
        $query = trim((string) $request->query->get('q', ''));
        $weightLoss = '1' === (string) $request->query->get('light')
            ? true
            : (NutritionalGoal::WEIGHT_LOSS === $user->getNutritionalGoal() && !$guestMode ? null : null);

        if ($guestMode) {
            $activeDiets = [];
        } elseif ($request->query->has('diets')) {
            $activeDiets = [];
            foreach ($request->query->all('diets') as $rawDiet) {
                $diet = \is_string($rawDiet) ? DietTag::tryFrom($rawDiet) : null;
                if (null !== $diet) {
                    $activeDiets[$diet->value] = $diet;
                }
            }
            $activeDiets = array_values($activeDiets);
        } else {
            $activeDiets = $user->getDefaultDiets();
        }

        $pantryItems = $pantryRepo->findForUser($user);
        $pantryIds = array_map(
            static fn ($item): string => $item->getIngredient()->getId()->toRfc4122(),
            $pantryItems,
        );

        $search = $catalog->search($user, $activeDiets, $category, $weightLoss, null, null, '' !== $query ? $query : null);
        $scored = $matcher->sortByMatch($search['recipes'], $pantryIds);
        $initialSlice = \array_slice($scored, 0, 24);

        $publicBadges = [];
        foreach ($initialSlice as $row) {
            $publicBadges[$row['recipe']->getId()->toRfc4122()] = $dietResolver->publicBadgesForRecipe($row['recipe']);
        }

        $allIngredients = $ingredients->findAllOrdered();

        return $this->render('app/pantry.html.twig', [
            'member' => $user,
            'pantry_items' => $pantryItems,
            'pantry_ids' => $pantryIds,
            'scored_recipes' => $initialSlice,
            'total_matches' => \count($scored),
            'notebook_map' => $search['notebook'],
            'public_badges' => $publicBadges,
            'all_diets' => DietTag::cases(),
            'active_diets' => array_map(static fn (DietTag $d): string => $d->value, $activeDiets),
            'default_diets' => array_map(static fn (DietTag $d): string => $d->value, $user->getDefaultDiets()),
            'guest_mode' => $guestMode,
            'categories' => RecipeCategory::cases(),
            'current_category' => $category,
            'search_query' => $query,
            'weight_loss' => true === $weightLoss,
            'all_ingredients' => $allIngredients,
            'ingredients_json' => array_map($presenter->ingredient(...), $allIngredients),
        ]);
    }
}
