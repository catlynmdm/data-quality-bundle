<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit\Rule;

use Catlyn\DataQualityBundle\Rule\Type\AllowedValuesRule;
use Catlyn\DataQualityBundle\Rule\Type\DateRangeRule;
use Catlyn\DataQualityBundle\Rule\Type\ForbiddenWordsRule;
use Catlyn\DataQualityBundle\Rule\Type\LengthRule;
use Catlyn\DataQualityBundle\Rule\Type\NumericRangeRule;
use Catlyn\DataQualityBundle\Rule\Type\RequiredRule;
use Catlyn\DataQualityBundle\Tests\Unit\RuleTestCase;

final class ValueRulesTest extends RuleTestCase
{
    public function testRequired(): void
    {
        $rule = new RequiredRule();
        self::assertFalse($rule->skipsEmptyValues());
        $this->assertPasses($rule, 'Blue shirt');
        $this->assertFails($rule, '');
        $this->assertFails($rule, '   ');
        $this->assertFails($rule, null);
        $this->assertFails($rule, []);
        $this->assertPasses($rule, 0);
        $this->assertPasses($rule, false);
    }

    public function testAllowedValues(): void
    {
        $rule = new AllowedValuesRule();
        $opts = ['values' => ['red', 'green', 'blue']];
        $this->assertPasses($rule, 'red', $opts);
        $this->assertPasses($rule, 'RED', $opts);
        $this->assertFails($rule, 'RED', $opts + ['case_sensitive' => true]);
        $this->assertFails($rule, 'purple', $opts);
        $this->assertFails($rule, ['red', 'purple'], $opts);
        $this->assertFails($rule, 'red', ['values' => ['red'], 'mode' => 'deny']);
        $this->assertPasses($rule, 'blue', ['values' => ['red'], 'mode' => 'deny']);
        self::assertArrayHasKey('values', $rule->validateOptions(['values' => []]));
    }

    public function testNumericRange(): void
    {
        $rule = new NumericRangeRule();
        $this->assertPasses($rule, 5, ['min' => 0, 'max' => 10]);
        $this->assertPasses($rule, '10', ['min' => 0, 'max' => 10]);
        $this->assertFails($rule, 11, ['min' => 0, 'max' => 10]);
        $this->assertFails($rule, 0, ['min' => 0, 'exclusive' => true]);
        $this->assertFails($rule, 2.5, ['min' => 0, 'integer_only' => true]);
        $this->assertFails($rule, 'lots', ['min' => 0]);
        self::assertArrayHasKey('min', $rule->validateOptions([]));
        self::assertArrayHasKey('max', $rule->validateOptions(['min' => 5, 'max' => 1]));
    }

    public function testLength(): void
    {
        $rule = new LengthRule();
        $this->assertPasses($rule, 'Hello', ['min' => 3, 'max' => 10]);
        $this->assertFails($rule, 'Hi', ['min' => 3]);
        $this->assertFails($rule, str_repeat('a', 11), ['max' => 10]);
        $this->assertPasses($rule, '<p>Hello</p>', ['max' => 5]);
        $this->assertPasses($rule, 'one two three', ['unit' => 'words', 'min' => 3]);
        $this->assertFails($rule, 'one two', ['unit' => 'words', 'min' => 3]);
        $partial = $this->check($rule, str_repeat('word ', 50), ['unit' => 'words', 'min' => 100, 'partial_credit' => true]);
        self::assertEqualsWithDelta(0.5, $partial->ratio, 0.01);
    }

    public function testDateRange(): void
    {
        $rule = new DateRangeRule();
        $this->assertPasses($rule, '2026-06-01', ['min' => '2026-01-01', 'max' => '2026-12-31']);
        $this->assertPasses($rule, '2026-12-31 18:00:00', ['max' => '2026-12-31']);
        $this->assertFails($rule, '2025-12-31', ['min' => '2026-01-01']);
    }

    public function testForbiddenWords(): void
    {
        $rule = new ForbiddenWordsRule();
        $this->assertFails($rule, 'Best price guaranteed', ['words' => ['guaranteed']]);
        $this->assertPasses($rule, 'Classic fit', ['words' => ['ass'], 'whole_word' => true]);
        $this->assertPasses($rule, 'Plain text', ['words' => ['lorem']]);
    }
}
