<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MealPlanSlot;
use App\Entity\User;
use App\Enum\MealSlotType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<MealPlanSlot>
 */
class MealPlanSlotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MealPlanSlot::class);
    }

    /**
     * @return list<MealPlanSlot>
     */
    public function findForUserBetween(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        /** @var list<MealPlanSlot> */
        return $this->createQueryBuilder('s')
            ->addSelect('r', 'ri', 'i')
            ->join('s.recipe', 'r')
            ->leftJoin('r.ingredients', 'ri')
            ->leftJoin('ri.ingredient', 'i')
            ->where('s.user = :user')
            ->andWhere('s.date BETWEEN :from AND :to')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('to', $to, 'date_immutable')
            ->orderBy('s.date', 'ASC')
            ->addOrderBy('s.mealType', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneAt(User $user, \DateTimeImmutable $date, MealSlotType $mealType): ?MealPlanSlot
    {
        /** @var MealPlanSlot|null */
        return $this->createQueryBuilder('s')
            ->where('s.user = :user')
            ->andWhere('s.date = :date')
            ->andWhere('s.mealType = :type')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('date', $date, 'date_immutable')
            ->setParameter('type', $mealType)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOwned(User $user, string $id): ?MealPlanSlot
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->findOneBy(['id' => Uuid::fromString($id), 'user' => $user]);
    }
}
