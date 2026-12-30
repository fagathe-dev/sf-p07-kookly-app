<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\User;
use App\Entity\UserPantry;
use App\Entity\UserTag;
use App\Enum\DietTag;
use App\Enum\NutritionalGoal;
use App\Exception\ApiProblem;
use App\Repository\IngredientRepository;
use App\Repository\UserPantryRepository;
use App\Repository\UserTagRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class AccountManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private IngredientRepository $ingredients,
        private UserPantryRepository $pantry,
        private UserTagRepository $tags,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<DietTag>|null $defaultDiets
     * @param list<string>|null  $excludedIngredientIds
     */
    public function updatePreferences(
        User $user,
        ?int $defaultServings,
        ?NutritionalGoal $nutritionalGoal,
        ?array $defaultDiets,
        ?array $excludedIngredientIds,
        ?bool $onboardingCompleted,
    ): void {
        if (null !== $excludedIngredientIds) {
            $known = $this->ingredients->findByIdsIndexed($excludedIngredientIds);
            $unknown = array_values(array_diff($excludedIngredientIds, array_keys($known)));
            if ([] !== $unknown) {
                throw ApiProblem::invalid(['excludedIngredientIds' => [\sprintf('Ingrédient(s) inconnu(s) : %s.', implode(', ', $unknown))]]);
            }
            $excludedIngredientIds = array_keys($known);
        }

        $user->updatePreferences($defaultServings, $nutritionalGoal, $defaultDiets, $excludedIngredientIds);
        if (true === $onboardingCompleted) {
            $user->completeOnboarding($this->clock->now());
        }
        $this->em->flush();
    }

    /**
     * @param list<string> $ingredientIds
     */
    public function syncPantry(User $user, array $ingredientIds): void
    {
        $wanted = $this->ingredients->findByIdsIndexed($ingredientIds);
        $now = $this->clock->now();

        foreach ($this->pantry->findForUser($user) as $item) {
            $id = $item->getIngredient()->getId()->toRfc4122();
            if (isset($wanted[$id])) {
                unset($wanted[$id]);
            } else {
                $this->em->remove($item);
            }
        }
        foreach ($wanted as $ingredient) {
            $this->em->persist(new UserPantry($user, $ingredient, $now));
        }

        $this->em->flush();
    }

    public function createTag(User $user, string $label, string $colorHex): UserTag
    {
        $tag = new UserTag($user, $label, $colorHex);
        $this->em->persist($tag);
        $this->em->flush();

        return $tag;
    }

    public function updateTag(User $user, string $tagId, string $label, string $colorHex): UserTag
    {
        $tag = $this->tags->findOwned($user, $tagId) ?? throw ApiProblem::notFound('Pastille introuvable.');
        $tag->rename($label, $colorHex);
        $this->em->flush();

        return $tag;
    }

    public function deleteTag(User $user, string $tagId): void
    {
        $tag = $this->tags->findOwned($user, $tagId) ?? throw ApiProblem::notFound('Pastille introuvable.');
        $this->em->remove($tag);
        $this->em->flush();
    }
}
