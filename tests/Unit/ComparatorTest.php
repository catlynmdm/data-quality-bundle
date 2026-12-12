<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit;

use Catlyn\DataQualityBundle\Rule\Comparator;
use PHPUnit\Framework\TestCase;

final class ComparatorTest extends TestCase
{
    public function testOperators(): void
    {
        self::assertTrue(Comparator::matches('', 'empty', null));
        self::assertTrue(Comparator::matches('x', 'not_empty', null));
        self::assertTrue(Comparator::matches('Shoes', 'equals', 'shoes'));
        self::assertTrue(Comparator::matches('a', 'in', 'a, b, c'));
        self::assertTrue(Comparator::matches('d', 'not_in', ['a', 'b']));
        self::assertTrue(Comparator::matches('Cotton blend', 'contains', 'cotton'));
        self::assertTrue(Comparator::matches('10', 'gt', 9));
        self::assertTrue(Comparator::matches(10, 'lte', '10'));
        self::assertFalse(Comparator::matches('abc', 'gt', 9));
        self::assertTrue(Comparator::matches('2026-05-01', 'lt', '2026-06-01'));
    }
}
