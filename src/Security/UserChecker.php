<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse l'ouverture de session tant que l'adresse e-mail n'a pas été vérifiée.
 * Exécuté en post-auth (après validation du mot de passe) pour ne pas révéler le statut
 * d'un compte à un tiers ne connaissant pas le mot de passe.
 */
final readonly class UserChecker implements UserCheckerInterface
{
    public const UNVERIFIED_MESSAGE = 'Veuillez vérifier votre adresse e-mail avant de vous connecter.';

    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && !$user->isVerified()) {
            throw new CustomUserMessageAccountStatusException(self::UNVERIFIED_MESSAGE);
        }
    }
}
