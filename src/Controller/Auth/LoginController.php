<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use App\Entity\User;
use App\Security\UserChecker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class LoginController extends AbstractController
{
    #[Route('/login', name: 'auth_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        $user = $this->getUser();
        if ($user instanceof User) {
            return $this->redirectToRoute($user->isOnboardingCompleted() ? 'app_pantry' : 'app_onboarding');
        }

        $error = $authenticationUtils->getLastAuthenticationError();
        $errorMessage = null;
        $isUnverified = false;

        if (null !== $error) {
            if ($error instanceof CustomUserMessageAccountStatusException) {
                $errorMessage = $error->getMessageKey();
                $isUnverified = UserChecker::UNVERIFIED_MESSAGE === $errorMessage;
            } elseif ($error instanceof TooManyLoginAttemptsAuthenticationException) {
                $errorMessage = 'Trop de tentatives de connexion. Veuillez patienter quelques minutes.';
            } elseif ($error instanceof BadCredentialsException) {
                $errorMessage = 'Identifiant ou mot de passe incorrect.';
            } else {
                $errorMessage = 'Connexion refusée. Vérifiez vos identifiants.';
            }
        }

        return $this->render('auth/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error_message' => $errorMessage,
            'is_unverified' => $isUnverified,
        ]);
    }

    #[Route('/logout', name: 'auth_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le firewall Symfony Security.');
    }
}
