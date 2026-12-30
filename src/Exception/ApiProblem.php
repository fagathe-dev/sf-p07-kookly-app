<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Erreur métier rendue en JSON par ApiExceptionListener ({ message, code, errors? }).
 */
final class ApiProblem extends HttpException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        int $statusCode,
        string $message,
        private readonly string $errorCode,
        private readonly array $errors = [],
    ) {
        parent::__construct($statusCode, $message);
    }

    public static function notFound(string $message = 'Ressource introuvable.'): self
    {
        return new self(404, $message, 'not_found');
    }

    public static function forbidden(string $message = 'Accès refusé.', string $code = 'forbidden'): self
    {
        return new self(403, $message, $code);
    }

    public static function unauthorized(string $message = 'Authentification requise.', string $code = 'unauthorized'): self
    {
        return new self(401, $message, $code);
    }

    public static function conflict(string $message, string $code = 'conflict'): self
    {
        return new self(409, $message, $code);
    }

    public static function tooManyRequests(): self
    {
        return new self(429, 'Trop de tentatives, réessayez dans une minute.', 'too_many_requests');
    }

    /**
     * @param array<string, list<string>> $errors
     */
    public static function invalid(array $errors, string $message = 'Données invalides.'): self
    {
        return new self(422, $message, 'validation_failed', $errors);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, list<string>> */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
