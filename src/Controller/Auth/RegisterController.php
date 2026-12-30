<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use App\Entity\User;
use App\Exception\ApiProblem;
use App\Service\Auth\AuthService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegisterController extends AbstractController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    #[Route('/register', name: 'auth_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        #[Target('public_mail.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $current = $this->getUser();
        if ($current instanceof User) {
            return $this->redirectToRoute($current->isOnboardingCompleted() ? 'app_pantry' : 'app_onboarding');
        }

        $form = [
            'username' => '',
            'email' => '',
            'firstname' => '',
        ];
        $fieldErrors = [];
        $globalError = null;

        if ($request->isMethod('POST')) {
            $form['username'] = trim((string) $request->request->get('username', ''));
            $form['email'] = trim((string) $request->request->get('email', ''));
            $form['firstname'] = trim((string) $request->request->get('firstname', ''));
            $password = (string) $request->request->get('password', '');
            $confirmPassword = (string) $request->request->get('confirm_password', '');

            if (!$this->isCsrfTokenValid('auth_register', (string) $request->request->get('_csrf_token'))) {
                $globalError = 'Jeton de sécurité expiré. Veuillez valider à nouveau le formulaire.';
            } elseif (!$limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                $globalError = 'Trop de tentatives. Veuillez patienter quelques minutes.';
            } elseif ($password !== $confirmPassword) {
                $fieldErrors['confirm_password'] = 'Les deux mots de passe ne correspondent pas.';
            } else {
                try {
                    $created = $this->auth->register(
                        $form['username'],
                        $form['email'],
                        $password,
                        '' !== $form['firstname'] ? $form['firstname'] : null,
                    );
                    $request->getSession()->set('_kookly_pending_verification_email', $created->getEmail());

                    return $this->redirectToRoute('auth_verify_email', ['registered' => '1']);
                } catch (ApiProblem $e) {
                    foreach ($e->getErrors() as $field => $messages) {
                        if (isset($messages[0])) {
                            $fieldErrors[$field] = $messages[0];
                        }
                    }
                    if ([] === $fieldErrors) {
                        $globalError = $e->getMessage();
                    }
                }
            }
        }

        return $this->render(
            'auth/register.html.twig',
            [
                'form' => $form,
                'errors' => $fieldErrors,
                'global_error' => $globalError,
            ],
            new Response(null, ([] !== $fieldErrors || null !== $globalError) ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }
}
