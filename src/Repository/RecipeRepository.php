<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use App\Service\Search\SearchNormalizer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Recipe>
 */
class RecipeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Recipe::class);
    }

    /**
     * @param list<string>|null $onlyIds
     *
     * @return list<Recipe>
     */
    public function findPublishedWithIngredients(?RecipeCategory $category = null, ?bool $weightLoss = null, ?array $onlyIds = null): array
    {
        $qb = $this->withIngredients($this->createQueryBuilder('r'))
            ->where('r.status = :published')
            ->setParameter('published', RecipePublishStatus::PUBLISHED)
            ->orderBy('r.title', 'ASC');

        if (null !== $category) {
            $qb->andWhere('r.category = :category')->setParameter('category', $category);
        }
        if (null !== $weightLoss) {
            $qb->andWhere('r.isWeightLoss = :weightLoss')->setParameter('weightLoss', $weightLoss);
        }
        if (null !== $onlyIds) {
            if ([] === $onlyIds) {
                return [];
            }
            $qb->andWhere('r.id IN (:ids)')->setParameter('ids', self::binaryIds($onlyIds));
        }

        /** @var list<Recipe> */
        return $qb->getQuery()->getResult();
    }

    public function findPublishedBySlugWithIngredients(string $slug): ?Recipe
    {
        /** @var Recipe|null */
        return $this->withIngredients($this->createQueryBuilder('r'))
            ->where('r.slug = :slug')
            ->andWhere('r.status = :published')
            ->setParameter('slug', trim($slug))
            ->setParameter('published', RecipePublishStatus::PUBLISHED)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findWithIngredients(string $id): ?Recipe
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        /** @var Recipe|null */
        return $this->withIngredients($this->createQueryBuilder('r'))
            ->where('r.id = :id')
            ->setParameter('id', Uuid::fromString($id), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Recipe>
     */
    public function findPublishedOrderedByUpdatedDesc(?int $limit = null): array
    {
        $qb = $this->withIngredients($this->createQueryBuilder('r'))
            ->where('r.status = :published')
            ->setParameter('published', RecipePublishStatus::PUBLISHED)
            ->orderBy('r.updatedAt', 'DESC')
            ->addOrderBy('r.title', 'ASC');

        if (null !== $limit) {
            // Pas de LIMIT direct sur un fetch-join OneToMany : on limite d'abord les IDs
            $idRows = $this->createQueryBuilder('r0')
                ->select('r0.id')
                ->where('r0.status = :published')
                ->setParameter('published', RecipePublishStatus::PUBLISHED)
                ->orderBy('r0.updatedAt', 'DESC')
                ->addOrderBy('r0.title', 'ASC')
                ->setMaxResults($limit)
                ->getQuery()
                ->getArrayResult();

            $ids = array_map(
                static fn (array $row): string => $row['id'] instanceof Uuid ? $row['id']->toRfc4122() : (string) $row['id'],
                $idRows,
            );
            if ([] === $ids) {
                return [];
            }

            $qb->andWhere('r.id IN (:ids)')->setParameter('ids', self::binaryIds($ids));
        }

        /** @var list<Recipe> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return array{items: list<Recipe>, total: int}
     */
    public function adminSearch(
        ?string $query,
        ?RecipePublishStatus $status,
        ?RecipeCategory $category,
        ?int $difficulty,
        int $page,
        int $limit,
    ): array {
        $qb = $this->createQueryBuilder('r')->orderBy('r.updatedAt', 'DESC');

        if (null !== $query && '' !== trim($query)) {
            $normalizedSlugNeedle = str_replace(' ', '-', SearchNormalizer::normalize($query));
            $qb->andWhere('LOWER(r.title) LIKE :q OR r.slug LIKE :q OR r.slug LIKE :slugQ')
                ->setParameter('q', '%'.mb_strtolower(trim($query)).'%')
                ->setParameter('slugQ', '%'.$normalizedSlugNeedle.'%');
        }
        if (null !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }
        if (null !== $category) {
            $qb->andWhere('r.category = :category')->setParameter('category', $category);
        }
        if (null !== $difficulty) {
            $qb->andWhere('r.difficulty = :difficulty')->setParameter('difficulty', $difficulty);
        }

        $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);
        $paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);
        $total = \count($paginator);

        /** @var list<Recipe> $pageItems */
        $pageItems = iterator_to_array($paginator->getIterator(), false);
        if ([] === $pageItems) {
            return ['items' => [], 'total' => $total];
        }

        $ids = array_map(static fn (Recipe $r): string => $r->getId()->toRfc4122(), $pageItems);
        /** @var list<Recipe> $loaded */
        $loaded = $this->withIngredients($this->createQueryBuilder('r'))
            ->where('r.id IN (:ids)')
            ->setParameter('ids', self::binaryIds($ids))
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($loaded as $recipe) {
            $byId[$recipe->getId()->toRfc4122()] = $recipe;
        }

        return [
            'items' => array_values(array_filter(array_map(static fn (string $id): ?Recipe => $byId[$id] ?? null, $ids))),
            'total' => $total,
        ];
    }

    /** @return array<string, int> */
    public function countByStatus(): array
    {
        return $this->countGroupedBy('status');
    }

    /** @return array<string, int> */
    public function countByCategory(): array
    {
        return $this->countGroupedBy('category');
    }

    public function slugExists(string $slug, ?Recipe $except = null): bool
    {
        $found = $this->findOneBy(['slug' => $slug]);

        return null !== $found && (null === $except || !$found->getId()->equals($except->getId()));
    }

    /**
     * Recettes publiées contenant un ingrédient donné, préchargées avec tous leurs ingrédients.
     *
     * @return list<Recipe>
     */
    public function findPublishedForIngredient(Ingredient $ingredient, ?int $limit = null): array
    {
        $qbIds = $this->createQueryBuilder('r0')
            ->select('r0.id')
            ->innerJoin('r0.ingredients', 'ri0')
            ->where('r0.status = :published')
            ->andWhere('ri0.ingredient = :ingredient')
            ->setParameter('published', RecipePublishStatus::PUBLISHED)
            ->setParameter('ingredient', $ingredient->getId(), 'uuid')
            ->orderBy('r0.title', 'ASC');

        if (null !== $limit) {
            $qbIds->setMaxResults($limit);
        }

        $rows = $qbIds->getQuery()->getArrayResult();
        $ids = array_map(
            static fn (array $row): string => $row['id'] instanceof Uuid ? $row['id']->toRfc4122() : (string) $row['id'],
            $rows,
        );

        return [] === $ids ? [] : $this->findPublishedWithIngredients(onlyIds: $ids);
    }

    /**
     * Recettes publiées similaires (même catégorie, hors recette courante).
     *
     * @return list<Recipe>
     */
    public function findRelatedPublished(Recipe $current, int $limit = 6): array
    {
        $rows = $this->createQueryBuilder('r0')
            ->select('r0.id')
            ->where('r0.status = :published')
            ->andWhere('r0.category = :category')
            ->andWhere('r0.id != :currentId')
            ->setParameter('published', RecipePublishStatus::PUBLISHED)
            ->setParameter('category', $current->getCategory())
            ->setParameter('currentId', $current->getId(), 'uuid')
            ->orderBy('r0.updatedAt', 'DESC')
            ->addOrderBy('r0.title', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        $ids = array_map(
            static fn (array $row): string => $row['id'] instanceof Uuid ? $row['id']->toRfc4122() : (string) $row['id'],
            $rows,
        );

        return [] === $ids ? [] : $this->findPublishedWithIngredients(onlyIds: $ids);
    }

    private function withIngredients(QueryBuilder $qb): QueryBuilder
    {
        return $qb->addSelect('ri', 'i')
            ->leftJoin('r.ingredients', 'ri')
            ->leftJoin('ri.ingredient', 'i');
    }

    /** @return array<string, int> */
    private function countGroupedBy(string $field): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select(\sprintf('r.%s AS value', $field), 'COUNT(r.id) AS total')
            ->groupBy(\sprintf('r.%s', $field))
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $value = $row['value'] instanceof \BackedEnum ? $row['value']->value : (string) $row['value'];
            $counts[$value] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private static function binaryIds(array $ids): array
    {
        return array_values(array_map(
            static fn (string $id): string => Uuid::fromString($id)->toBinary(),
            array_filter($ids, Uuid::isValid(...)),
        ));
    }
}
