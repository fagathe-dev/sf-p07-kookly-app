<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Ingredient;
use App\Service\Ingredient\IngredientIconsExporter;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Symfony\Contracts\Service\ResetInterface;

#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
final class IngredientIconsListener implements ResetInterface
{
    private bool $dirty = false;

    public function __construct(private readonly IngredientIconsExporter $exporter)
    {
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $this->markIfIngredient($args->getObject());
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $this->markIfIngredient($args->getObject());
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $this->markIfIngredient($args->getObject());
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if (!$this->dirty) {
            return;
        }
        $this->dirty = false;
        $this->exporter->export();
    }

    public function reset(): void
    {
        $this->dirty = false;
    }

    private function markIfIngredient(object $entity): void
    {
        if ($entity instanceof Ingredient) {
            $this->dirty = true;
        }
    }
}
