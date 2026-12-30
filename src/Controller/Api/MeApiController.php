<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Account\PantryRequest;
use App\Dto\Account\PreferencesRequest;
use App\Dto\Account\TagRequest;
use App\Exception\ApiProblem;
use App\Presenter\AccountPresenter;
use App\Service\Account\AccountManager;
use App\Service\Account\ProfileService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/me')]
#[IsGranted('ROLE_USER')]
final class MeApiController extends AbstractApiController
{
    public function __construct(
        private readonly AccountManager $account,
        private readonly AccountPresenter $presenter,
    ) {
    }

    #[Route('', name: 'api_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        return $this->json($this->presenter->me($this->currentUser()));
    }

    #[Route('/preferences', name: 'api_me_preferences', methods: ['PATCH'])]
    public function preferences(#[MapRequestPayload] PreferencesRequest $payload): JsonResponse
    {
        $user = $this->currentUser();
        $this->account->updatePreferences(
            $user,
            $payload->defaultServings,
            $payload->nutritionalGoal,
            $payload->defaultDiets,
            $payload->excludedIngredientIds,
            $payload->onboardingCompleted,
        );

        return $this->json($this->presenter->me($user));
    }

    #[Route('/pantry', name: 'api_me_pantry', methods: ['PUT'])]
    public function pantry(#[MapRequestPayload] PantryRequest $payload): JsonResponse
    {
        $user = $this->currentUser();
        $this->account->syncPantry($user, $payload->ingredientIds);

        return $this->json($this->presenter->me($user));
    }

    #[Route('/tags', name: 'api_me_tags_create', methods: ['POST'])]
    public function createTag(#[MapRequestPayload] TagRequest $payload): JsonResponse
    {
        return $this->json(
            $this->presenter->tag($this->account->createTag($this->currentUser(), $payload->label, $payload->colorHex)),
            Response::HTTP_CREATED,
        );
    }

    #[Route('/tags/{id}', name: 'api_me_tags_update', methods: ['PUT'])]
    public function updateTag(string $id, #[MapRequestPayload] TagRequest $payload): JsonResponse
    {
        return $this->json(
            $this->presenter->tag($this->account->updateTag($this->currentUser(), $id, $payload->label, $payload->colorHex)),
        );
    }

    #[Route('/tags/{id}', name: 'api_me_tags_delete', methods: ['DELETE'])]
    public function deleteTag(string $id): Response
    {
        $this->account->deleteTag($this->currentUser(), $id);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/delete-request', name: 'api_me_delete_request', methods: ['POST'])]
    public function requestDeletion(ProfileService $profile): JsonResponse
    {
        $ttl = $profile->requestDeletion($this->currentUser());

        return $this->json([
            'expiresIn' => $ttl,
            'message' => 'Un code de confirmation à 6 chiffres vous a été envoyé par e-mail.',
        ]);
    }

    #[Route('', name: 'api_me_delete', methods: ['DELETE'])]
    public function deleteAccount(Request $request, ProfileService $profile, Security $security): Response
    {
        $decoded = '' !== $request->getContent() ? json_decode($request->getContent(), true) : [];
        $code = \is_array($decoded) ? trim((string) ($decoded['code'] ?? '')) : '';
        if ('' === $code) {
            throw ApiProblem::invalid(['code' => ['Veuillez saisir le code à 6 chiffres reçu par e-mail.']]);
        }

        $user = $this->currentUser();
        $profile->deleteAccount($user, $code);
        $security->logout(false);
        if ($request->hasSession()) {
            $request->getSession()->invalidate();
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
