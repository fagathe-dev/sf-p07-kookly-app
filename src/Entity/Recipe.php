<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use App\Media\MediaPath;
use App\Repository\RecipeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @phpstan-type RecipeStep array{order: int, instruction: string, durationMinutes?: int}
 */
#[ORM\Entity(repositoryClass: RecipeRepository::class)]
#[ORM\Table(name: 'recipes')]
#[ORM\UniqueConstraint(name: 'uniq_recipes_slug', columns: ['slug'])]
#[ORM\Index(name: 'idx_recipes_status', columns: ['status'])]
class Recipe
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 160)]
    private string $title;

    #[ORM\Column(length: 180)]
    private string $slug;

    #[ORM\Column(type: 'text')]
    private string $description = '';

    #[ORM\Column(length: 20, enumType: RecipePublishStatus::class)]
    private RecipePublishStatus $status = RecipePublishStatus::DRAFT;

    #[ORM\Column(length: 20, enumType: RecipeCategory::class)]
    private RecipeCategory $category;

    #[ORM\Column(type: 'smallint')]
    private int $difficulty = 1;

    #[ORM\Column]
    private int $prepTimeMinutes = 0;

    #[ORM\Column]
    private int $cookTimeMinutes = 0;

    #[ORM\Column]
    private int $baseServings = 2;

    #[ORM\Column]
    private int $kcalPerServing = 0;

    #[ORM\Column]
    private bool $isWeightLoss = false;

    /** Chemin relatif à public/ sans slash initial (« uploads/recipes/… », « images/recipes/… »). */
    #[ORM\Column(name: 'image_url', length: 255)]
    private string $image = '';

    /** @var list<RecipeStep> */
    #[ORM\Column(type: 'json')]
    private array $steps = [];

    /** @var Collection<int, RecipeIngredient> */
    #[ORM\OneToMany(targetEntity: RecipeIngredient::class, mappedBy: 'recipe', cascade: ['persist'], orphanRemoval: true)]
    private Collection $ingredients;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $title, string $slug, RecipeCategory $category, \DateTimeImmutable $now)
    {
        $this->id = Uuid::v7();
        $this->title = $title;
        $this->slug = $slug;
        $this->category = $category;
        $this->ingredients = new ArrayCollection();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * @param list<array{order?: int, instruction: string, durationMinutes?: int|null}> $steps
     */
    public function describe(
        string $title,
        string $slug,
        string $description,
        RecipeCategory $category,
        int $difficulty,
        int $prepTimeMinutes,
        int $cookTimeMinutes,
        int $baseServings,
        int $kcalPerServing,
        bool $isWeightLoss,
        string $image,
        array $steps,
        \DateTimeImmutable $now,
    ): void {
        $this->title = trim($title);
        $this->slug = $slug;
        $this->description = trim($description);
        $this->category = $category;
        $this->difficulty = max(1, min(5, $difficulty));
        $this->prepTimeMinutes = max(0, $prepTimeMinutes);
        $this->cookTimeMinutes = max(0, $cookTimeMinutes);
        $this->baseServings = max(1, $baseServings);
        $this->kcalPerServing = max(0, $kcalPerServing);
        $this->isWeightLoss = $isWeightLoss;
        $this->image = MediaPath::normalize($image) ?? '';
        $this->steps = self::normalizeSteps($steps);
        $this->updatedAt = $now;
    }

    public function publish(\DateTimeImmutable $now): void
    {
        $this->changeStatus(RecipePublishStatus::PUBLISHED, $now);
    }

    public function changeStatus(RecipePublishStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->updatedAt = $now;
    }

    public function addIngredient(RecipeIngredient $line): void
    {
        if (!$this->ingredients->contains($line)) {
            $this->ingredients->add($line);
        }
    }

    public function clearIngredients(): void
    {
        $this->ingredients->clear();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getStatus(): RecipePublishStatus
    {
        return $this->status;
    }

    public function isPublished(): bool
    {
        return RecipePublishStatus::PUBLISHED === $this->status;
    }

    public function getCategory(): RecipeCategory
    {
        return $this->category;
    }

    public function getDifficulty(): int
    {
        return $this->difficulty;
    }

    public function getPrepTimeMinutes(): int
    {
        return $this->prepTimeMinutes;
    }

    public function getCookTimeMinutes(): int
    {
        return $this->cookTimeMinutes;
    }

    public function getTotalTimeMinutes(): int
    {
        return $this->prepTimeMinutes + $this->cookTimeMinutes;
    }

    public function getBaseServings(): int
    {
        return $this->baseServings;
    }

    public function getKcalPerServing(): int
    {
        return $this->kcalPerServing;
    }

    public function isWeightLoss(): bool
    {
        return $this->isWeightLoss;
    }

    public function getImagePath(): string
    {
        return $this->image;
    }

    public function getImage(string $domain): ?string
    {
        return MediaPath::absolute($domain, $this->image);
    }

    /** @return list<RecipeStep> */
    public function getSteps(): array
    {
        return $this->steps;
    }

    /** @return Collection<int, RecipeIngredient> */
    public function getIngredients(): Collection
    {
        return $this->ingredients;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param list<array{order?: int, instruction: string, durationMinutes?: int|null}> $steps
     *
     * @return list<RecipeStep>
     */
    private static function normalizeSteps(array $steps): array
    {
        usort($steps, static fn (array $a, array $b): int => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

        $normalized = [];
        foreach (array_values($steps) as $index => $step) {
            $item = ['order' => $index + 1, 'instruction' => trim($step['instruction'])];
            if (isset($step['durationMinutes']) && $step['durationMinutes'] > 0) {
                $item['durationMinutes'] = (int) $step['durationMinutes'];
            }
            $normalized[] = $item;
        }

        return $normalized;
    }
}
