<?php

declare(strict_types=1);

namespace App\Presenter;

use App\Entity\User;
use App\Entity\UserTag;
use App\Enum\DietTag;
use App\Media\PublicUrlGenerator;
use App\Repository\UserPantryRepository;
use App\Repository\UserTagRepository;

final readonly class AccountPresenter
{
    public function __construct(
        private UserTagRepository $tags,
        private UserPantryRepository $pantry,
        private PublicUrlGenerator $urls,
    ) {
    }

    /**
     * @return array{id: string, username: string, email: string, roles: list<string>}
     */
    public function identity(User $user): array
    {
        return [
            'id' => $user->getId()->toRfc4122(),
            'username' => $user->getUsername(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
        ];
    }

    /** @return array<string, mixed> */
    public function me(User $user): array
    {
        return [
            ...$this->identity($user),
            'firstname' => $user->getFirstname(),
            'lastname' => $user->getLastname(),
            'displayName' => $user->getDisplayName(),
            'avatarUrl' => $user->getAvatar($this->urls->domain()),
            'isVerified' => $user->isVerified(),
            'createdAt' => $user->getCreatedAt()->format(\DATE_ATOM),
            'defaultServings' => $user->getDefaultServings(),
            'nutritionalGoal' => $user->getNutritionalGoal()->value,
            'defaultDiets' => array_map(static fn (DietTag $d): string => $d->value, $user->getDefaultDiets()),
            'excludedIngredientIds' => $user->getExcludedIngredientIds(),
            'onboardingCompleted' => $user->isOnboardingCompleted(),
            'tags' => array_map($this->tag(...), $this->tags->findForUser($user)),
            'pantry' => $this->pantry->ingredientIdsFor($user),
        ];
    }

    /** @return array{id: string, label: string, colorHex: string} */
    public function tag(UserTag $tag): array
    {
        return [
            'id' => $tag->getId()->toRfc4122(),
            'label' => $tag->getLabel(),
            'colorHex' => $tag->getColorHex(),
        ];
    }
}
