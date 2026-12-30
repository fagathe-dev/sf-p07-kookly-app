<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Recipe;
use App\Entity\User;
use App\Entity\UserRecipe;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserRecipe>
 */
class UserRecipeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserRecipe::class);
    }

    /**
     * @return array<string, UserRecipe>
     */
    public function findForUserIndexedByRecipe(User $user): array
    {
        /** @var list<UserRecipe> $entries */
        $entries = $this->createQueryBuilder('ur')
            ->addSelect('t')
            ->leftJoin('ur.tags', 't')
            ->where('ur.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($entries as $entry) {
            $indexed[$entry->getRecipe()->getId()->toRfc4122()] = $entry;
        }

        return $indexed;
    }

    public function findOneFor(User $user, Recipe $recipe): ?UserRecipe
    {
        return $this->findOneBy(['user' => $user, 'recipe' => $recipe]);
    }
}
