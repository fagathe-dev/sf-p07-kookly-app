<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Command\AdminUserManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Branche `core-php:create-admin-user` et `app:create-admin` sur l'entité User de Kookly.
 */
#[AsAlias(AdminUserManagerInterface::class)]
final readonly class AdminUserManager implements AdminUserManagerInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private PasswordPolicy $passwordPolicy,
        private ClockInterface $clock,
    ) {
    }

    public function getAdminRoles(): array
    {
        return ['admin' => 'ROLE_ADMIN'];
    }

    public function usernameExists(string $username): bool
    {
        return null !== $this->users->findOneByUsername($username);
    }

    public function emailExists(string $email): bool
    {
        return null !== $this->users->findOneByEmail($email);
    }

    public function createAdmin(string $username, string $email, string $plainPassword, string $role): void
    {
        $this->passwordPolicy->assertStrong($plainPassword);

        $now = $this->clock->now();
        $user = new User($email, [$role], $now, $username);
        $user->changePassword($this->hasher->hashPassword($user, $plainPassword));
        $user->verifyEmail($now);
        $user->completeOnboarding($now);

        $this->em->persist($user);
        $this->em->flush();
    }
}
