<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserRequest;
use App\Enum\UserRequestType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserRequest>
 */
class UserRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserRequest::class);
    }

    public function findOneByTokenHash(string $tokenHash, UserRequestType $type): ?UserRequest
    {
        return $this->findOneBy(['tokenHash' => $tokenHash, 'type' => $type]);
    }

    public function findLatestPending(User $user, UserRequestType $type): ?UserRequest
    {
        return $this->findOneBy(['user' => $user, 'type' => $type, 'usedAt' => null], ['createdAt' => 'DESC']);
    }

    /** @return list<UserRequest> */
    public function findPending(User $user, UserRequestType $type): array
    {
        return $this->findBy(['user' => $user, 'type' => $type, 'usedAt' => null]);
    }

    public function deleteExpiredBefore(\DateTimeImmutable $limit): int
    {
        return (int) $this->createQueryBuilder('r')
            ->delete()
            ->where('r.expiresAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();
    }
}
