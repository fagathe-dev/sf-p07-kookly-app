<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Enum\DietTag;
use App\Enum\NutritionalGoal;
use App\Exception\ApiProblem;
use App\Presenter\CatalogPresenter;
use App\Repository\IngredientRepository;
use App\Service\Account\AccountManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mon-espace')]
#[IsGranted('ROLE_USER')]
final class OnboardingController extends AbstractController
{
    #[Route('/onboarding', name: 'app_onboarding', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        IngredientRepository $ingredients,
        CatalogPresenter $catalogPresenter,
        AccountManager $account,
    ): Response {
        $user = $this->getUser();
        \assert($user instanceof User);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('submit', (string) $request->request->get('_csrf_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité expiré. Veuillez réessayer.');

                return $this->redirectToRoute('app_onboarding');
            }

            $diets = [];
            foreach ($request->request->all('diets') as $rawDiet) {
                $diet = \is_string($rawDiet) ? DietTag::tryFrom($rawDiet) : null;
                if (null !== $diet) {
                    $diets[$diet->value] = $diet;
                }
            }

            $goal = NutritionalGoal::tryFrom((string) $request->request->get('nutritionalGoal', ''))
                ?? NutritionalGoal::BALANCE;
            $servings = max(1, min(12, (int) $request->request->get('defaultServings', $user->getDefaultServings())));
            $excluded = array_values(array_filter(
                array_map('strval', $request->request->all('excludedIngredientIds')),
                static fn (string $id): bool => '' !== trim($id),
            ));

            try {
                $account->updatePreferences($user, $servings, $goal, array_values($diets), $excluded, true);
                $this->addFlash('success', 'Bienvenue sur Kookly ! Vos préférences alimentaires sont enregistrées.');

                return $this->redirectToRoute('app_pantry');
            } catch (ApiProblem $problem) {
                $this->addFlash('danger', $problem->getMessage());
            }
        }

        $allIngredients = $ingredients->findAllOrdered();

        return $this->render('app/onboarding.html.twig', [
            'member' => $user,
            'all_diets' => DietTag::cases(),
            'goals' => NutritionalGoal::cases(),
            'couple_diets' => [DietTag::VEGAN->value, DietTag::GLUTEN_FREE->value, DietTag::LACTOSE_FREE->value],
            'selected_diets' => array_map(static fn (DietTag $d): string => $d->value, $user->getDefaultDiets()),
            'ingredients' => $allIngredients,
            'ingredients_json' => array_map($catalogPresenter->ingredient(...), $allIngredients),
        ]);
    }
}
