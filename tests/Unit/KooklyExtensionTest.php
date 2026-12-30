<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Recipe\RecipeScaler;
use App\Twig\KooklyExtension;
use PHPUnit\Framework\TestCase;

final class KooklyExtensionTest extends TestCase
{
    public function testRendersEmojiSanitizesSvgAndFallsBackOnUnknownSlug(): void
    {
        $tmpFile = sys_get_temp_dir().'/kk_icons_test_'.bin2hex(random_bytes(4)).'.json';
        file_put_contents($tmpFile, json_encode([
            'avocat' => '🥑',
            'courgette' => '<svg viewBox="0 0 64 64" onload="alert(1)"><script>alert(2)</script><circle cx="10" cy="10" r="5"/></svg>',
        ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        try {
            $ext = new KooklyExtension(new RecipeScaler(), $tmpFile);

            $emojiHtml = $ext->ingredientIcon('avocat', 'Avocat');
            self::assertStringContainsString('🥑', $emojiHtml);
            self::assertStringContainsString('aria-label="Avocat"', $emojiHtml);

            $svgHtml = $ext->ingredientIcon('courgette', 'Courgette', 'lg');
            self::assertStringContainsString('<svg', $svgHtml);
            self::assertStringNotContainsString('onload', $svgHtml);
            self::assertStringNotContainsString('<script', $svgHtml);
            self::assertStringContainsString('kk-ingredient-icon-lg', $svgHtml);

            $fallbackHtml = $ext->ingredientIcon('inconnu');
            self::assertStringContainsString(KooklyExtension::DEFAULT_FALLBACK_EMOJI, $fallbackHtml);
            self::assertStringContainsString('aria-hidden="true"', $fallbackHtml);

            self::assertSame('1,5', $ext->formatQuantity(1.5));
            self::assertSame('3', $ext->formatQuantity(3.0));
        } finally {
            @unlink($tmpFile);
        }
    }
}
