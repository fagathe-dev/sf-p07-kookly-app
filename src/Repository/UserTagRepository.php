<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserTag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<UserTag>
 */
class UserTagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserTag::class);
    }

    /** @return list<UserTag> */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['label' => 'ASC']);
    }

    public function findOwned(User $user, string $id): ?UserTag
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->findOneBy(['id' => Uuid::fromString($id), 'user' => $user]);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<UserTag>
     */
    public function findOwnedByIds(User $user, array $ids): array
    {
        $binary = array_values(array_map(
            static fn (string $id): string => Uuid::fromString($id)->toBinary(),
            array_filter(array_unique($ids), Uuid::isValid(...)),
        ));
        if ([] === $binary) {
            return [];
        }

        /** @var list<UserTag> */
        return $this->createQueryBuilder('t')
            ->where('t.user = :user')
            ->andWhere('t.id IN (:ids)')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('ids', $binary)
            ->getQuery()
            ->getResult();
    }
}
