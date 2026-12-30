<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\RecipePayload;
use App\Dto\Admin\RecipeStepPayload;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Enum\RecipePublishStatus;
use App\Exception\ApiProblem;
use App\Media\PublicUrlGenerator;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

final readonly class RecipeWriter
{
    public function __construct(
        private EntityManagerInterface $em,
        private RecipeRepository $recipes,
        private IngredientRepository $ingredients,
        private SluggerInterface $slugger,
        private ClockInterface $clock,
        private PublicUrlGenerator $urls,
    ) {
    }

    public function find(string $id): Recipe
    {
        return $this->recipes->findWithIngredients($id) ?? throw ApiProblem::notFound('Recette introuvable.');
    }

    public function create(RecipePayload $payload): Recipe
    {
        $now = $this->clock->now();
        $recipe = new Recipe($payload->title, '', $payload->category, $now);
        $this->apply($recipe, $payload, true);
        $this->em->persist($recipe);
        $this->em->flush();

        return $recipe;
    }

    public function update(string $id, RecipePayload $payload): Recipe
    {
        $recipe = $this->find($id);
        $this->apply($recipe, $payload, false);
        $this->em->flush();

        return $recipe;
    }

    public function changeStatus(string $id, RecipePublishStatus $status): Recipe
    {
        $recipe = $this->find($id);
        if (RecipePublishStatus::PUBLISHED === $status && ($recipe->getIngredients()->isEmpty() || [] === $recipe->getSteps())) {
            throw ApiProblem::invalid(['status' => ['Ajoutez au moins un ingrédient et une étape avant de publier.']]);
        }
        $recipe->changeStatus($status, $this->clock->now());
        $this->em->flush();

        return $recipe;
    }

    public function delete(string $id): void
    {
        $this->em->remove($this->find($id));
        $this->em->flush();
    }

    private function apply(Recipe $recipe, RecipePayload $payload, bool $isNew): void
    {
        $now = $this->clock->now();
        $ingredients = $this->ingredients->findByIdsIndexed(array_map(
            static fn ($line): string => $line->ingredientId,
            $payload->ingredients,
        ));

        $errors = [];
        foreach ($payload->ingredients as $index => $line) {
            if (!isset($ingredients[$line->ingredientId])) {
                $errors[\sprintf('ingredients[%d].ingredientId', $index)] = ['Ingrédient inconnu.'];
            }
        }
        if ([] !== $errors) {
            throw ApiProblem::invalid($errors);
        }

        if (RecipePublishStatus::PUBLISHED === $payload->status && ([] === $payload->ingredients || [] === $payload->steps)) {
            throw ApiProblem::invalid(['status' => ['Une recette publiée doit contenir au moins un ingrédient et une étape.']]);
        }

        $recipe->describe(
            $payload->title,
            $this->resolveSlug($payload, $isNew ? null : $recipe),
            $payload->description,
            $payload->category,
            $payload->difficulty,
            $payload->prepTimeMinutes,
            $payload->cookTimeMinutes,
            $payload->baseServings,
            $payload->kcalPerServing,
            $payload->isWeightLoss,
            $this->urls->toPath($payload->imageUrl) ?? '',
            array_map(static fn (RecipeStepPayload $step): array => array_filter([
                'order' => $step->order,
                'instruction' => $step->instruction,
                'durationMinutes' => $step->durationMinutes,
            ], static fn ($value): bool => null !== $value), $payload->steps),
            $now,
        );

        $recipe->clearIngredients();
        foreach ($payload->ingredients as $line) {
            new RecipeIngredient(
                $recipe,
                $ingredients[$line->ingredientId],
                $line->quantity,
                $line->unit,
                $line->isScalable,
                $line->alternatives,
            );
        }

        $recipe->changeStatus($payload->status, $now);
    }

    private function resolveSlug(RecipePayload $payload, ?Recipe $current): string
    {
        if (null !== $payload->slug && '' !== trim($payload->slug)) {
            $slug = trim($payload->slug);
            if ($this->recipes->slugExists($slug, $current)) {
                throw ApiProblem::invalid(['slug' => [\sprintf('Le slug « %s » est déjà utilisé.', $slug)]]);
            }

            return $slug;
        }

        $base = $this->slugger->slug($payload->title)->lower()->truncate(170)->toString();
        $slug = $base;
        for ($i = 2; $this->recipes->slugExists($slug, $current); ++$i) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
