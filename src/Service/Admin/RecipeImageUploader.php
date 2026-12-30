<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Exception\ApiProblem;
use App\Media\MediaPath;
use Fagathe\CorePhp\Uploader\FileUploadException;
use Fagathe\CorePhp\Uploader\UploaderService;
use Fagathe\CorePhp\Uploader\UploaderValidationService;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class RecipeImageUploader
{
    public const MAX_SIZE = 5 * 1024 * 1024;
    public const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/svg+xml'];

    public function __construct(
        private UploaderService $uploader,
        private UploaderValidationService $validator,
    ) {
    }

    public function upload(?UploadedFile $file): string
    {
        if (null === $file || !$file->isValid()) {
            throw ApiProblem::invalid(['file' => ['Aucun fichier valide reçu (champ « file »).']]);
        }

        /** @var array<string>|bool $result */
        $result = $this->validator
            ->setAllowedMimeTypes(self::ALLOWED_MIMES)
            ->setMaxSize(self::MAX_SIZE)
            ->validate($file);
        if (true !== $result) {
            throw ApiProblem::invalid(['file' => array_values($result)]);
        }

        try {
            $upload = $this->uploader->setUploadDirectory('recipes')->upload($file);
        } catch (FileUploadException $e) {
            throw ApiProblem::invalid(['file' => [$e->getMessage()]]);
        }

        return (string) MediaPath::normalize($upload->relativePath);
    }
}
