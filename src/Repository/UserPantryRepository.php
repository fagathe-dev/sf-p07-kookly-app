<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserPantry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserPantry>
 */
class UserPantryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserPantry::class);
    }

    /** @return list<UserPantry> */
    public function findForUser(User $user): array
    {
        /** @var list<UserPantry> */
        return $this->createQueryBuilder('p')
            ->addSelect('i')
            ->join('p.ingredient', 'i')
            ->where('p.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('i.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<string> */
    public function ingredientIdsFor(User $user): array
    {
        return array_map(
            static fn (UserPantry $item): string => $item->getIngredient()->getId()->toRfc4122(),
            $this->findForUser($user),
        );
    }
}
