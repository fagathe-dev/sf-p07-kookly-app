<?php

declare(strict_types=1);

namespace App\Media;

/**
 * Chemins de fichiers publics (public/uploads/…, public/images/…).
 *
 * Convention de stockage en base : chemin relatif à public/, SANS slash initial.
 * L'URL complète est toujours reconstruite via absolute() : domaine sans slash final + '/' + chemin.
 */
final class MediaPath
{
    private function __construct()
    {
    }

    /** Normalise un chemin avant stockage ; une URL absolue http(s) externe est conservée telle quelle. */
    public static function normalize(?string $path): ?string
    {
        if (null === $path) {
            return null;
        }

        $path = trim(str_replace('\\', '/', $path));
        if ('' === $path) {
            return null;
        }
        if (self::isAbsoluteUrl($path)) {
            return $path;
        }

        $path = ltrim($path, '/');

        return '' === $path ? null : (string) preg_replace('#/{2,}#', '/', $path);
    }

    /** URL complète : « https://kookly.exemple.fr » + « / » + « images/recipes/… ». */
    public static function absolute(string $domain, ?string $path): ?string
    {
        $path = self::normalize($path);
        if (null === $path) {
            return null;
        }
        if (self::isAbsoluteUrl($path)) {
            return $path;
        }

        return rtrim($domain, '/').'/'.$path;
    }

    /** Ramène une URL du domaine applicatif (ou un chemin) à son chemin relatif de stockage. */
    public static function fromUrl(string $domain, ?string $urlOrPath): ?string
    {
        $value = self::normalize($urlOrPath);
        if (null === $value) {
            return null;
        }

        $domain = rtrim($domain, '/');
        if ('' !== $domain && str_starts_with(strtolower($value), strtolower($domain).'/')) {
            return self::normalize(substr($value, \strlen($domain)));
        }

        return $value;
    }

    public static function isAbsoluteUrl(string $value): bool
    {
        return 1 === preg_match('#^https?://#i', $value);
    }
}
