<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit;

use Catlyn\DataQualityBundle\Rule\Type\LengthRule;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class ValueNormalizerTest extends RuleTestCase
{
    public function testBlockTagsSeparateWords(): void
    {
        $html = '<p>Fanless design, 1.2 kg.</p><ul><li>2.5K display</li><li>Up to 18 h battery</li></ul>';

        self::assertSame('Fanless design, 1.2 kg. 2.5K display Up to 18 h battery', ValueNormalizer::plainText($html));
        self::assertSame('first line second line', ValueNormalizer::plainText('first line<br>second line'));
    }

    public function testInlineTagsDoNotSplitWords(): void
    {
        self::assertSame('Waterproof jacket', ValueNormalizer::plainText('<b>Water</b>proof <em>jacket</em>'));
    }

    public function testWordCountOfHtml(): void
    {
        $html = '<p>One two three.</p><ul><li>Four five</li><li>Six</li></ul>';

        $this->assertPasses(new LengthRule(), $html, ['unit' => 'words', 'min' => 6, 'max' => 6]);
    }
}
