<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use App\Exception\ApiProblem;
use App\Service\Account\ProfileService;
use App\Service\Auth\AuthService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class VerifyEmailController extends AbstractController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ProfileService $profile,
    ) {
    }

    #[Route('/verify-email', name: 'auth_verify_email', methods: ['GET', 'POST'])]
    public function verifyEmail(
        Request $request,
        Security $security,
        #[Target('public_mail.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $token = trim((string) $request->query->get('token', ''));
        $error = null;
        $sentMessage = null;

        if ('' !== $token && $request->isMethod('GET')) {
            try {
                $user = $this->auth->verifyEmail($token);
                $security->login($user, 'form_login', 'main');
                $this->addFlash('success', 'Votre adresse e-mail est vérifiée. Bienvenue sur Kookly !');

                return $this->redirectToRoute($user->isOnboardingCompleted() ? 'app_pantry' : 'app_onboarding');
            } catch (ApiProblem $e) {
                $tokenErrors = $e->getErrors()['token'] ?? [];
                $error = $tokenErrors[0] ?? $e->getMessage();
            }
        }

        $pendingEmail = (string) ($request->query->get('email')
            ?? ($request->hasSession() ? $request->getSession()->get('_kookly_pending_verification_email', '') : ''));

        if ($request->isMethod('POST')) {
            $pendingEmail = trim((string) $request->request->get('identifier', ''));
            if (!$this->isCsrfTokenValid('auth_resend_verification', (string) $request->request->get('_csrf_token'))) {
                $error = 'Jeton de sécurité expiré. Veuillez réessayer.';
            } elseif (!$limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                $error = 'Trop de demandes. Veuillez patienter quelques minutes.';
            } elseif ('' === $pendingEmail) {
                $error = 'Veuillez saisir votre nom d\'utilisateur ou votre adresse e-mail.';
            } else {
                $this->auth->resendVerification($pendingEmail);
                $sentMessage = 'Si ce compte est en attente de vérification, un nouveau lien vous a été envoyé.';
            }
        }

        return $this->render('auth/verify_email.html.twig', [
            'registered' => '1' === (string) $request->query->get('registered'),
            'pending_email' => $pendingEmail,
            'ttl_hours' => AuthService::VERIFICATION_TTL_HOURS,
            'error' => $error,
            'sent_message' => $sentMessage,
        ]);
    }

    #[Route('/confirm-email-change', name: 'auth_confirm_email_change', methods: ['GET'])]
    public function confirmEmailChange(Request $request): Response
    {
        $token = trim((string) $request->query->get('token', ''));
        if ('' === $token) {
            return $this->render('auth/confirm_email_change.html.twig', [
                'ok' => false,
                'message' => 'Lien de confirmation incomplet.',
            ], new Response(null, Response::HTTP_BAD_REQUEST));
        }

        try {
            $this->profile->confirmEmailChange($token);

            return $this->render('auth/confirm_email_change.html.twig', [
                'ok' => true,
                'message' => 'Votre nouvelle adresse e-mail est désormais enregistrée.',
            ]);
        } catch (ApiProblem $e) {
            $tokenErrors = $e->getErrors()['token'] ?? [];

            return $this->render('auth/confirm_email_change.html.twig', [
                'ok' => false,
                'message' => $tokenErrors[0] ?? $e->getMessage(),
            ], new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY));
        }
    }
}
