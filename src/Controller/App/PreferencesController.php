<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Enum\DietTag;
use App\Enum\NutritionalGoal;
use App\Exception\ApiProblem;
use App\Media\PublicUrlGenerator;
use App\Presenter\CatalogPresenter;
use App\Repository\IngredientRepository;
use App\Repository\UserTagRepository;
use App\Service\Account\AccountManager;
use App\Service\Account\ProfileService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mon-espace')]
#[IsGranted('ROLE_USER')]
final class PreferencesController extends AbstractController
{
    private const TAG_COLORS = ['#4F46E5', '#10B981', '#F59E0B', '#EF4444', '#EC4899', '#06B6D4', '#8B5CF6'];

    #[Route('/preferences', name: 'app_preferences', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        IngredientRepository $ingredients,
        UserTagRepository $tagsRepo,
        AccountManager $account,
        ProfileService $profile,
        CatalogPresenter $presenter,
        PublicUrlGenerator $urls,
        Security $security,
    ): Response {
        $user = $this->getUser();
        \assert($user instanceof User);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('submit', (string) $request->request->get('_csrf_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité expiré. Veuillez réessayer.');

                return $this->redirectToRoute('app_preferences');
            }

            $section = (string) $request->request->get('_section', '');
            try {
                switch ($section) {
                    case 'preferences':
                        $diets = [];
                        foreach ($request->request->all('diets') as $rawDiet) {
                            $diet = \is_string($rawDiet) ? DietTag::tryFrom($rawDiet) : null;
                            if (null !== $diet) {
                                $diets[$diet->value] = $diet;
                            }
                        }
                        $goal = NutritionalGoal::tryFrom((string) $request->request->get('nutritionalGoal', ''))
                            ?? $user->getNutritionalGoal();
                        $servings = max(1, min(12, (int) $request->request->get('defaultServings', $user->getDefaultServings())));
                        $excluded = array_values(array_filter(
                            array_map('strval', $request->request->all('excludedIngredientIds')),
                            static fn (string $id): bool => '' !== trim($id),
                        ));
                        $account->updatePreferences($user, $servings, $goal, array_values($diets), $excluded, true);
                        $this->addFlash('success', 'Vos préférences alimentaires ont été mises à jour.');
                        break;

                    case 'profile':
                        $profile->updateProfile(
                            $user,
                            (string) $request->request->get('username', ''),
                            (string) $request->request->get('firstname', ''),
                            (string) $request->request->get('lastname', ''),
                        );
                        $avatarFile = $request->files->get('avatar');
                        if (null !== $avatarFile) {
                            $profile->updateAvatar($user, $avatarFile);
                        }
                        $this->addFlash('success', 'Votre profil a été enregistré.');
                        break;

                    case 'email':
                        $newEmail = $profile->requestEmailChange($user, (string) $request->request->get('email', ''));
                        $this->addFlash('success', \sprintf('Un lien de confirmation a été envoyé à %s.', $newEmail));
                        break;

                    case 'password':
                        $nextPassword = (string) $request->request->get('newPassword', '');
                        $confirmPassword = (string) $request->request->get('confirmPassword', '');
                        if ($nextPassword !== $confirmPassword) {
                            throw ApiProblem::invalid(['confirmPassword' => ['La confirmation ne correspond pas au nouveau mot de passe.']]);
                        }
                        $profile->changePassword(
                            $user,
                            (string) $request->request->get('currentPassword', ''),
                            $nextPassword,
                        );
                        $this->addFlash('success', 'Votre mot de passe a été modifié.');
                        break;

                    case 'delete_confirm':
                        $profile->deleteAccount($user, (string) $request->request->get('code', ''));
                        $security->logout(false);
                        if ($request->hasSession()) {
                            $request->getSession()->invalidate();
                        }

                        return $this->redirectToRoute('public_home');
                }
            } catch (ApiProblem $problem) {
                $firstField = array_values($problem->getErrors())[0][0] ?? null;
                $this->addFlash('danger', $firstField ?? $problem->getMessage());
            }

            return $this->redirectToRoute('app_preferences');
        }

        $allIngredients = $ingredients->findAllOrdered();
        $excludedMap = array_flip($user->getExcludedIngredientIds());
        $excludedIngredients = array_values(array_filter(
            $allIngredients,
            static fn ($ing): bool => isset($excludedMap[$ing->getId()->toRfc4122()]),
        ));

        return $this->render('app/preferences.html.twig', [
            'member' => $user,
            'avatar_url' => $user->getAvatar($urls->domain()),
            'all_diets' => DietTag::cases(),
            'selected_diets' => array_map(static fn (DietTag $d): string => $d->value, $user->getDefaultDiets()),
            'goals' => NutritionalGoal::cases(),
            'tags' => $tagsRepo->findForUser($user),
            'tag_colors' => self::TAG_COLORS,
            'all_ingredients' => $allIngredients,
            'excluded_ids' => $user->getExcludedIngredientIds(),
            'excluded_ingredients' => $excludedIngredients,
            'ingredients_json' => array_map($presenter->ingredient(...), $allIngredients),
        ]);
    }
}
