<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit;

use Catlyn\DataQualityBundle\Field\FieldPath;
use PHPUnit\Framework\TestCase;

final class FieldPathTest extends TestCase
{
    public function testParsesEveryKind(): void
    {
        $plain = FieldPath::parse('name');
        self::assertSame(FieldPath::KIND_FIELD, $plain->kind);
        self::assertSame('name', $plain->field);

        $brick = FieldPath::parse('brick:specs.Shoe.size');
        self::assertSame(['brick', 'specs', 'Shoe', 'size'], [$brick->kind, $brick->container, $brick->type, $brick->field]);
        self::assertSame('brick:specs.Shoe.size', $brick->toString());

        $cs = FieldPath::parse('classification:attributes.3.17');
        self::assertSame(FieldPath::KIND_CLASSIFICATION, $cs->kind);
        self::assertSame('17', $cs->field);
    }

    public function testSyntaxCheck(): void
    {
        self::assertTrue(FieldPath::isValidSyntax('ean'));
        self::assertTrue(FieldPath::isValidSyntax('collection:prices.Price.amount'));
        self::assertFalse(FieldPath::isValidSyntax('brick:specs.size'));
        self::assertFalse(FieldPath::isValidSyntax('name; DROP TABLE'));
        self::assertFalse(FieldPath::isValidSyntax(''));
    }
}
