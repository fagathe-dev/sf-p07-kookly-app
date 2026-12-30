<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Redirige tout membre connecté n'ayant pas encore terminé son onboarding vers /mon-espace/onboarding
 * lorsqu'il accède à une autre page de l'espace membre (/mon-espace/*).
 */
#[AsEventListener(event: KernelEvents::CONTROLLER, priority: -5)]
final readonly class OnboardingGateListener
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/mon-espace')) {
            return;
        }

        if ('app_onboarding' === $request->attributes->get('_route')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || $user->isOnboardingCompleted()) {
            return;
        }

        $url = $this->urls->generate('app_onboarding');
        $event->setController(static fn (): RedirectResponse => new RedirectResponse($url));
    }
}
