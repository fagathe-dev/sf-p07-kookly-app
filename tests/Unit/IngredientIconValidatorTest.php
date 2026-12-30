<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Ingredient\IngredientIconValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IngredientIconValidatorTest extends TestCase
{
    /** @return iterable<string, array{string|null}> */
    public static function validIcons(): iterable
    {
        yield 'vide' => [null];
        yield 'emoji' => ['🥑'];
        yield 'emoji composé' => ['🍋‍🟩'];
        yield 'svg' => ['<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg"><circle cx="32" cy="32" r="20" fill="#4F46E5"/></svg>'];
    }

    /** @return iterable<string, array{string}> */
    public static function dangerousIcons(): iterable
    {
        yield 'script' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
        yield 'onload' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>'];
        yield 'javascript:' => ['<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><text>x</text></a></svg>'];
        yield 'foreignObject' => ['<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><div/></foreignObject></svg>'];
        yield 'image externe' => ['<svg xmlns="http://www.w3.org/2000/svg"><image href="https://evil.example/x.png"/></svg>'];
        yield 'xml invalide' => ['<svg xmlns="http://www.w3.org/2000/svg"><g></svg>'];
        yield 'html' => ['<img src=x>'];
    }

    #[DataProvider('validIcons')]
    public function testAcceptsEmojiAndSafeSvg(?string $icon): void
    {
        self::assertSame([], (new IngredientIconValidator())->errors($icon));
    }

    #[DataProvider('dangerousIcons')]
    public function testRejectsDangerousContent(string $icon): void
    {
        self::assertNotSame([], (new IngredientIconValidator())->errors($icon));
    }
}
