<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\User;
use App\Media\MediaPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaPathTest extends TestCase
{
    /** @return iterable<string, array{string|null, string|null}> */
    public static function storedPaths(): iterable
    {
        yield 'relatif' => ['uploads/avatars/a.jpg', 'uploads/avatars/a.jpg'];
        yield 'slash initial' => ['/uploads/avatars/a.jpg', 'uploads/avatars/a.jpg'];
        yield 'antislashs Windows' => ['uploads\\recipes\\tarte.jpg', 'uploads/recipes/tarte.jpg'];
        yield 'doubles slashes' => ['//uploads//recipes///tarte.jpg', 'uploads/recipes/tarte.jpg'];
        yield 'URL externe conservée' => ['https://cdn.example.org/x.jpg', 'https://cdn.example.org/x.jpg'];
        yield 'vide' => ['  ', null];
        yield 'null' => [null, null];
    }

    #[DataProvider('storedPaths')]
    public function testNormalize(?string $input, ?string $expected): void
    {
        self::assertSame($expected, MediaPath::normalize($input));
    }

    public function testAbsoluteAlwaysHasExactlyOneSlashBetweenDomainAndPath(): void
    {
        foreach (['https://kookly.fr', 'https://kookly.fr/'] as $domain) {
            foreach (['uploads/a.jpg', '/uploads/a.jpg'] as $path) {
                self::assertSame('https://kookly.fr/uploads/a.jpg', MediaPath::absolute($domain, $path));
            }
        }
        self::assertNull(MediaPath::absolute('https://kookly.fr', ''));
    }

    public function testFromUrlStripsTheAppDomainOnly(): void
    {
        self::assertSame('uploads/recipes/t.jpg', MediaPath::fromUrl('https://kookly.fr', 'https://kookly.fr/uploads/recipes/t.jpg'));
        self::assertSame('uploads/recipes/t.jpg', MediaPath::fromUrl('https://kookly.fr', '/uploads/recipes/t.jpg'));
        self::assertSame('https://cdn.example.org/t.jpg', MediaPath::fromUrl('https://kookly.fr', 'https://cdn.example.org/t.jpg'));
    }

    public function testUserStoresRelativeAvatarAndSupportsExplicitOrDerivedUsername(): void
    {
        $user = new User('photo@kookly.test');
        $user->changeAvatar('\\uploads\\avatars\\0193\\moi.webp', new \DateTimeImmutable());

        self::assertSame('photo', $user->getUsername());
        self::assertSame('uploads/avatars/0193/moi.webp', $user->getAvatarPath());
        self::assertSame('https://kookly.fr/uploads/avatars/0193/moi.webp', $user->getAvatar('https://kookly.fr'));
    }
}
