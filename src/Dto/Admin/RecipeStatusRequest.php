<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\RecipePublishStatus;

final readonly class RecipeStatusRequest
{
    public function __construct(
        public RecipePublishStatus $status,
    ) {
    }
}
