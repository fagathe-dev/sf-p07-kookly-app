<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use App\Exception\ApiProblem;
use App\Service\Auth\AuthService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class PasswordResetController extends AbstractController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    #[Route('/forgot-password', name: 'auth_forgot_password', methods: ['GET', 'POST'])]
    public function forgotPassword(
        Request $request,
        #[Target('public_mail.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $identifier = '';
        $error = null;
        $doneMessage = null;

        if ($request->isMethod('POST')) {
            $identifier = trim((string) $request->request->get('identifier', ''));
            if (!$this->isCsrfTokenValid('auth_forgot_password', (string) $request->request->get('_csrf_token'))) {
                $error = 'Jeton de sécurité expiré. Veuillez réessayer.';
            } elseif (!$limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                $error = 'Trop de demandes. Veuillez patienter quelques minutes.';
            } elseif ('' === $identifier) {
                $error = 'Veuillez saisir votre nom d\'utilisateur ou votre adresse e-mail.';
            } else {
                $this->auth->forgotPassword($identifier);
                $doneMessage = 'Si un compte correspond à cet identifiant, un lien de réinitialisation vient de vous être envoyé.';
            }
        }

        return $this->render('auth/forgot_password.html.twig', [
            'identifier' => $identifier,
            'error' => $error,
            'done_message' => $doneMessage,
        ]);
    }

    #[Route('/reset-password', name: 'auth_reset_password', methods: ['GET', 'POST'])]
    public function resetPassword(Request $request): Response
    {
        $token = trim((string) ($request->request->get('token') ?? $request->query->get('token', '')));
        $errors = [];
        $globalError = '' === $token ? 'Lien de réinitialisation incomplet.' : null;

        if ($request->isMethod('POST') && '' !== $token) {
            $password = (string) $request->request->get('password', '');
            $confirmPassword = (string) $request->request->get('confirm_password', '');

            if (!$this->isCsrfTokenValid('auth_reset_password', (string) $request->request->get('_csrf_token'))) {
                $globalError = 'Jeton de sécurité expiré. Veuillez réessayer.';
            } elseif ($password !== $confirmPassword) {
                $errors['confirm_password'] = 'Les deux mots de passe ne correspondent pas.';
            } else {
                try {
                    $this->auth->resetPassword($token, $password);
                    $this->addFlash('success', 'Votre mot de passe a été réinitialisé. Vous pouvez vous connecter.');

                    return $this->redirectToRoute('auth_login');
                } catch (ApiProblem $e) {
                    foreach ($e->getErrors() as $field => $messages) {
                        if (isset($messages[0])) {
                            $errors[$field] = $messages[0];
                        }
                    }
                    if (isset($errors['token'])) {
                        $globalError = $errors['token'];
                        unset($errors['token']);
                    } elseif ([] === $errors) {
                        $globalError = $e->getMessage();
                    }
                }
            }
        }

        return $this->render(
            'auth/reset_password.html.twig',
            [
                'token' => $token,
                'errors' => $errors,
                'global_error' => $globalError,
            ],
            new Response(null, ([] !== $errors || (null !== $globalError && $request->isMethod('POST'))) ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }
}
