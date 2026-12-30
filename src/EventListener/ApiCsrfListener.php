<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Exception\ApiProblem;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Exige un jeton CSRF valide (en-tête X-CSRF-Token) sur toute requête mutante vers /api/*.
 */
#[AsEventListener(event: KernelEvents::CONTROLLER, priority: 0)]
final readonly class ApiCsrfListener
{
    public const TOKEN_ID = 'kookly_api';
    public const HEADER_NAME = 'X-CSRF-Token';

    public function __construct(private CsrfTokenManagerInterface $csrf)
    {
    }

    public function __invoke(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        if ($request->isMethodSafe()) {
            return;
        }

        $tokenValue = (string) ($request->headers->get(self::HEADER_NAME) ?? $request->request->get('_csrf_token', ''));
        if ('' === $tokenValue || !$this->csrf->isTokenValid(new CsrfToken(self::TOKEN_ID, $tokenValue))) {
            throw ApiProblem::forbidden('Jeton CSRF invalide ou expiré. Rechargez la page.', 'invalid_csrf_token');
        }
    }
}
