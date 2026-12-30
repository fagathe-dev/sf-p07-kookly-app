<?php

declare(strict_types=1);

namespace App\Service\Notebook;

use App\Entity\Recipe;
use App\Entity\User;
use App\Entity\UserRecipe;
use App\Enum\UserRecipeStatus;
use App\Repository\UserRecipeRepository;
use App\Repository\UserTagRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class NotebookManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRecipeRepository $entries,
        private UserTagRepository $tags,
        private ClockInterface $clock,
    ) {
    }

    public function toggleBookmark(User $user, Recipe $recipe): ?UserRecipe
    {
        $entry = $this->entries->findOneFor($user, $recipe);

        if (null === $entry) {
            $entry = new UserRecipe($user, $recipe);
            $this->em->persist($entry);
        } elseif (UserRecipeStatus::BOOKMARKED === $entry->getStatus()) {
            if (!$entry->unbookmark()) {
                $this->em->remove($entry);
                $this->em->flush();

                return null;
            }
        } else {
            $entry->bookmark();
        }

        $this->em->flush();

        return $entry;
    }

    public function markCooked(User $user, Recipe $recipe, ?int $rating, ?string $personalNote): UserRecipe
    {
        $entry = $this->findOrCreate($user, $recipe);
        $entry->markCooked($this->clock->now(), $rating, $personalNote);
        $this->em->flush();

        return $entry;
    }

    /**
     * @param list<string> $tagIds
     */
    public function replaceTags(User $user, Recipe $recipe, array $tagIds): UserRecipe
    {
        $entry = $this->findOrCreate($user, $recipe);
        $entry->replaceTags($this->tags->findOwnedByIds($user, $tagIds));
        $this->em->flush();

        return $entry;
    }

    private function findOrCreate(User $user, Recipe $recipe): UserRecipe
    {
        $entry = $this->entries->findOneFor($user, $recipe);
        if (null === $entry) {
            $entry = new UserRecipe($user, $recipe);
            $this->em->persist($entry);
        }

        return $entry;
    }
}
