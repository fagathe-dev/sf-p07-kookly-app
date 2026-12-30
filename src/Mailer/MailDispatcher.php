<?php

declare(strict_types=1);

namespace App\Mailer;

use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Mailer\AbstractMailerHandler;
use Fagathe\CorePhp\Mailer\Exception\MailerExceptionInterface;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

final class MailDispatcher
{
    use LoggerTrait;

    public function __construct(
        #[AutowireLocator(MailHandlerInterface::TAG, defaultIndexMethod: 'getDtoClass')]
        private readonly ContainerInterface $handlers,
    ) {
    }

    /**
     * @throws MailerExceptionInterface
     */
    public function dispatch(object $dto): void
    {
        $this->resolveHandler($dto)->send($dto);
    }

    public function dispatchSilently(object $dto): bool
    {
        try {
            $this->resolveHandler($dto)->send($dto);

            return true;
        } catch (MailerExceptionInterface) {
            return false;
        } catch (\Throwable $e) {
            $this->generateLog(
                LoggerLevelEnum::Error,
                ['message' => "Échec inattendu lors de l'envoi d'un e-mail", 'data' => ['dto' => $dto::class], 'exception' => $e],
                ['action' => 'mailer.dispatch_silently.error'],
            );

            return false;
        }
    }

    /** @return AbstractMailerHandler<object> */
    private function resolveHandler(object $dto): AbstractMailerHandler
    {
        if (!$this->handlers->has($dto::class)) {
            throw new \InvalidArgumentException(\sprintf('Aucun handler ne prend en charge le DTO "%s".', $dto::class));
        }

        /** @var AbstractMailerHandler<object> */
        return $this->handlers->get($dto::class);
    }
}
