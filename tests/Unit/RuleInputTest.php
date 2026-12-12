<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit;

use Catlyn\DataQualityBundle\Model\Rule;
use Catlyn\DataQualityBundle\Rule\ObjectRuleRegistry;
use Catlyn\DataQualityBundle\Rule\Type\CustomServiceRule;
use Catlyn\DataQualityBundle\Rule\Type\GtinRule;
use Catlyn\DataQualityBundle\Rule\Type\RelationCountRule;
use PHPUnit\Framework\TestCase;

final class RuleInputTest extends TestCase
{
    public function testWrongJsonTypesDoNotBreakARule(): void
    {
        $rule = Rule::fromArray(['name' => ['x'], 'fieldPath' => ['y'], 'type' => [], 'localeScope' => [], 'message' => ['z'], 'locales' => ['en', ['de'], 'en']]);

        self::assertSame('', $rule->name);
        self::assertSame('', $rule->fieldPath);
        self::assertSame('', $rule->type);
        self::assertNull($rule->message);
        self::assertSame(['en', ''], $rule->locales);
    }

    public function testWeightMustBeANumber(): void
    {
        self::assertNan(Rule::fromArray(['weight' => 'abc'])->weight);
        self::assertNan(Rule::fromArray(['weight' => [5]])->weight);
        self::assertSame(7.5, Rule::fromArray(['weight' => '7.5'])->weight);
        self::assertSame(10.0, Rule::fromArray(['weight' => null])->weight);
    }

    public function testRelationCountLimits(): void
    {
        $rule = new RelationCountRule();

        self::assertSame([], $rule->validateOptions(['min' => 1, 'max' => 3]));
        self::assertArrayHasKey('max', $rule->validateOptions(['min' => 5, 'max' => 1]));
        self::assertArrayHasKey('min', $rule->validateOptions(['min' => -3]));
    }

    public function testGtinLengths(): void
    {
        $rule = new GtinRule();

        self::assertSame([], $rule->validateOptions(['lengths' => ['8', '13']]));
        self::assertSame([], $rule->validateOptions([]));
        self::assertArrayHasKey('lengths', $rule->validateOptions(['lengths' => ['abc']]));
    }

    public function testCustomServiceMustBeRegistered(): void
    {
        $rule = new CustomServiceRule(new ObjectRuleRegistry());

        self::assertArrayHasKey('service', $rule->validateOptions(['service' => 'ghost']));
    }
}
