<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Search\SearchNormalizer;
use PHPUnit\Framework\TestCase;

final class SearchNormalizerTest extends TestCase
{
    public function testStripsAccentsLigaturesAndPunctuation(): void
    {
        self::assertSame('creme brulee a la vanille', SearchNormalizer::normalize('Crème brûlée à la vanille'));
        self::assertSame('poelee d oeufs brouilles', SearchNormalizer::normalize('Poêlée d’œufs brouillés'));
        self::assertSame('gateau aux peches facon grand mere', SearchNormalizer::normalize('Gâteau aux pêches — façon grand-mère !'));
        self::assertSame('', SearchNormalizer::normalize('   '));
        self::assertSame('', SearchNormalizer::normalize(null));
    }

    public function testMatchesTokensRegardlessOfAccentsOrWordOrder(): void
    {
        $haystack = 'Tarte rustique aux pêches rôties & crème d’amande';

        self::assertTrue(SearchNormalizer::matchesTokens($haystack, SearchNormalizer::tokenize('tarte peches')));
        self::assertTrue(SearchNormalizer::matchesTokens($haystack, SearchNormalizer::tokenize('Tarte Pêches Crème')));
        self::assertTrue(SearchNormalizer::matchesTokens($haystack, SearchNormalizer::tokenize('creme amande')));
        self::assertFalse(SearchNormalizer::matchesTokens($haystack, SearchNormalizer::tokenize('tarte chocolat')));
    }
}
