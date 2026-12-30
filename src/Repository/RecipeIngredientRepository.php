<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ingredient;
use App\Entity\RecipeIngredient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<RecipeIngredient>
 */
class RecipeIngredientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RecipeIngredient::class);
    }

    public function countRecipesUsing(Ingredient $ingredient): int
    {
        return (int) $this->createQueryBuilder('ri')
            ->select('COUNT(DISTINCT IDENTITY(ri.recipe))')
            ->where('ri.ingredient = :ingredient')
            ->setParameter('ingredient', $ingredient->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<string> $ingredientIds
     *
     * @return array<string, int>
     */
    public function usageCounts(array $ingredientIds): array
    {
        if ([] === $ingredientIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('ri')
            ->select('IDENTITY(ri.ingredient) AS ingredientId', 'COUNT(DISTINCT IDENTITY(ri.recipe)) AS usages')
            ->where('ri.ingredient IN (:ids)')
            ->setParameter('ids', array_map(static fn (string $id): string => Uuid::fromString($id)->toBinary(), $ingredientIds))
            ->groupBy('ri.ingredient')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[self::uuidString($row['ingredientId'])] = (int) $row['usages'];
        }

        return $counts;
    }

    /**
     * @return list<array{ingredientId: string, name: string, recipeCount: int}>
     */
    public function topIngredients(int $limit): array
    {
        $rows = $this->createQueryBuilder('ri')
            ->select('i.id AS ingredientId', 'i.name AS name', 'COUNT(DISTINCT IDENTITY(ri.recipe)) AS recipeCount')
            ->join('ri.ingredient', 'i')
            ->groupBy('i.id', 'i.name')
            ->orderBy('recipeCount', 'DESC')
            ->addOrderBy('i.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'ingredientId' => self::uuidString($row['ingredientId']),
            'name' => (string) $row['name'],
            'recipeCount' => (int) $row['recipeCount'],
        ], $rows);
    }

    private static function uuidString(mixed $value): string
    {
        if ($value instanceof Uuid) {
            return $value->toRfc4122();
        }

        $value = (string) $value;

        return 16 === \strlen($value)
            ? Uuid::fromBinary($value)->toRfc4122()
            : Uuid::fromString($value)->toRfc4122();
    }
}
