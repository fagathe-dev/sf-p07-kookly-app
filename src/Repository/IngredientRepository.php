<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Enum\IngredientAisle;
use App\Enum\RecipePublishStatus;
use App\Service\Search\SearchNormalizer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Ingredient>
 */
class IngredientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ingredient::class);
    }

    /** @return list<Ingredient> */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['name' => 'ASC']);
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, Ingredient> indexé par UUID
     */
    public function findByIdsIndexed(array $ids): array
    {
        $uuids = array_values(array_filter(array_map(
            static fn (string $id): ?string => Uuid::isValid($id) ? Uuid::fromString($id)->toBinary() : null,
            array_unique($ids),
        )));
        if ([] === $uuids) {
            return [];
        }

        /** @var list<Ingredient> $ingredients */
        $ingredients = $this->createQueryBuilder('i')
            ->where('i.id IN (:ids)')
            ->setParameter('ids', $uuids)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($ingredients as $ingredient) {
            $indexed[$ingredient->getId()->toRfc4122()] = $ingredient;
        }

        return $indexed;
    }

    /**
     * @return array{items: list<Ingredient>, total: int}
     */
    public function search(?string $query, ?IngredientAisle $aisle, ?bool $isPantryStaple, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('i')->orderBy('i.name', 'ASC');

        if (null !== $query && '' !== trim($query)) {
            $normalizedSlugNeedle = str_replace(' ', '-', SearchNormalizer::normalize($query));
            $qb->andWhere('LOWER(i.name) LIKE :q OR i.slug LIKE :q OR i.slug LIKE :slugQ')
                ->setParameter('q', '%'.mb_strtolower(trim($query)).'%')
                ->setParameter('slugQ', '%'.$normalizedSlugNeedle.'%');
        }
        if (null !== $aisle) {
            $qb->andWhere('i.aisle = :aisle')->setParameter('aisle', $aisle);
        }
        if (null !== $isPantryStaple) {
            $qb->andWhere('i.isPantryStaple = :staple')->setParameter('staple', $isPantryStaple);
        }

        $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);
        $paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);

        /** @var list<Ingredient> $items */
        $items = iterator_to_array($paginator->getIterator(), false);

        return ['items' => $items, 'total' => \count($paginator)];
    }

    public function slugExists(string $slug, ?Ingredient $except = null): bool
    {
        $found = $this->findOneBy(['slug' => $slug]);

        return null !== $found && (null === $except || !$found->getId()->equals($except->getId()));
    }

    public function findOneBySlug(string $slug): ?Ingredient
    {
        return $this->findOneBy(['slug' => mb_strtolower(trim($slug))]);
    }

    /**
     * Nombre de recettes publiées utilisant chaque ingrédient, indexé par slug d'ingrédient.
     *
     * @return array<string, int>
     */
    public function countPublishedRecipesBySlug(): array
    {
        $rows = $this->getEntityManager()
            ->createQuery(
                'SELECT i.slug AS slug, COUNT(DISTINCT r.id) AS total
                 FROM '.Recipe::class.' r
                 JOIN r.ingredients ri
                 JOIN ri.ingredient i
                 WHERE r.status = :published
                 GROUP BY i.slug',
            )
            ->setParameter('published', RecipePublishStatus::PUBLISHED)
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['slug']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Ingrédients les plus présents dans les recettes publiées (pour le maillage interne).
     *
     * @return list<array{ingredient: Ingredient, recipeCount: int}>
     */
    public function findPopularInPublishedRecipes(int $limit = 12): array
    {
        $counts = $this->countPublishedRecipesBySlug();
        if ([] === $counts) {
            return [];
        }

        arsort($counts);
        $topSlugs = \array_slice(array_keys($counts), 0, $limit);

        /** @var list<Ingredient> $found */
        $found = $this->createQueryBuilder('i')
            ->where('i.slug IN (:slugs)')
            ->setParameter('slugs', $topSlugs)
            ->getQuery()
            ->getResult();

        $bySlug = [];
        foreach ($found as $ing) {
            $bySlug[$ing->getSlug()] = $ing;
        }

        $ordered = [];
        foreach ($topSlugs as $slug) {
            if (isset($bySlug[$slug])) {
                $ordered[] = [
                    'ingredient' => $bySlug[$slug],
                    'recipeCount' => $counts[$slug] ?? 0,
                ];
            }
        }

        return $ordered;
    }

    /**
     * Autres ingrédients du même rayon utilisés dans le catalogue publié.
     *
     * @return list<Ingredient>
     */
    public function findSiblingsInAisle(Ingredient $ingredient, int $limit = 10): array
    {
        /** @var list<Ingredient> */
        return $this->createQueryBuilder('i')
            ->where('i.aisle = :aisle')
            ->andWhere('i.id != :id')
            ->setParameter('aisle', $ingredient->getAisle())
            ->setParameter('id', $ingredient->getId(), 'uuid')
            ->orderBy('i.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
