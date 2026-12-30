<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Exception\ApiProblem;
use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
final class ApiExceptionListener
{
    use LoggerTrait;

    public function __construct(
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $exception = $event->getThrowable();
        if ($exception instanceof AuthenticationException) {
            return;
        }

        if ($exception instanceof AccessDeniedException || $exception instanceof AccessDeniedHttpException) {
            $user = $event->getRequest()->getSession()->has('_security_main') ? true : false;
            if (!$user && null === $event->getRequest()->attributes->get('_security_user')) {
                // Laisse le firewall appeler AppAuthenticationEntryPoint si non connecté
                if ($exception instanceof AccessDeniedException) {
                    return;
                }
            }

            $event->setResponse(new JsonResponse([
                'message' => 'Accès refusé.',
                'code' => 'forbidden',
            ], 403));

            return;
        }

        $status = 500;
        $code = 'internal_error';
        $message = 'Une erreur interne est survenue.';
        $errors = [];
        $headers = [];

        if ($exception instanceof ApiProblem) {
            $status = $exception->getStatusCode();
            $code = $exception->getErrorCode();
            $message = $exception->getMessage();
            $errors = $exception->getErrors();
        } elseif ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            $headers = $exception->getHeaders();
            $previous = $exception->getPrevious();
            if ($previous instanceof ValidationFailedException) {
                $code = 'validation_failed';
                $message = 'Données invalides.';
                $errors = self::violations($previous->getViolations());
            } else {
                $code = match ($status) {
                    400 => 'bad_request',
                    403 => 'forbidden',
                    404 => 'not_found',
                    405 => 'method_not_allowed',
                    415 => 'unsupported_media_type',
                    422 => 'validation_failed',
                    429 => 'too_many_requests',
                    default => 'http_error',
                };
                $message = match ($status) {
                    404 => 'Ressource introuvable.',
                    400, 422 => 'Requête invalide.',
                    default => $exception->getMessage() ?: 'Erreur.',
                };
            }
        } else {
            $this->generateLog(
                LoggerLevelEnum::Critical,
                ['message' => 'Exception non gérée sur une route API', 'exception' => $exception],
                ['action' => 'api.unhandled_exception'],
            );
            if ($this->debug) {
                $message = $exception->getMessage();
            }
        }

        $body = ['message' => $message, 'code' => $code];
        if ([] !== $errors) {
            $body['errors'] = $errors;
        }

        $event->setResponse(new JsonResponse($body, $status, $headers));
    }

    /** @return array<string, list<string>> */
    private static function violations(ConstraintViolationListInterface $violations): array
    {
        $errors = [];
        foreach ($violations as $violation) {
            $path = $violation->getPropertyPath() ?: 'global';
            $errors[$path][] = (string) $violation->getMessage();
        }

        return $errors;
    }
}
