<?php

declare(strict_types=1);

namespace App\Media;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Construit les URLs publiques des fichiers servis depuis public/ à partir de DEFAULT_URI.
 */
final readonly class PublicUrlGenerator
{
    public function __construct(
        #[Autowire('%env(resolve:DEFAULT_URI)%')]
        private string $domain,
    ) {
    }

    public function domain(): string
    {
        return rtrim($this->domain, '/');
    }

    public function url(?string $path): ?string
    {
        return MediaPath::absolute($this->domain, $path);
    }

    public function toPath(?string $urlOrPath): ?string
    {
        return MediaPath::fromUrl($this->domain, $urlOrPath);
    }
}
