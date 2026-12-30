<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Redirection après connexion :
 * - si l'onboarding n'est pas encore complété → /mon-espace/onboarding ;
 * - si une URL cible interne était mémorisée en session → cette URL ;
 * - sinon → /admin pour un administrateur si la cible était /admin, ou /mon-espace/frigo.
 */
final class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    use TargetPathTrait;

    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $user = $token->getUser();
        if ($user instanceof User && !$user->isOnboardingCompleted()) {
            return new RedirectResponse($this->urls->generate('app_onboarding'));
        }

        if ($request->hasSession()) {
            $targetPath = $this->getTargetPath($request->getSession(), 'main');
            if (null !== $targetPath && '' !== $targetPath) {
                $this->removeTargetPath($request->getSession(), 'main');

                return new RedirectResponse($targetPath);
            }
        }

        return new RedirectResponse($this->urls->generate('app_pantry'));
    }
}
