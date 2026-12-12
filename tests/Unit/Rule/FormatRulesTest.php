<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit\Rule;

use Catlyn\DataQualityBundle\Rule\Type\AlphanumericRule;
use Catlyn\DataQualityBundle\Rule\Type\DataTypeRule;
use Catlyn\DataQualityBundle\Rule\Type\GtinRule;
use Catlyn\DataQualityBundle\Rule\Type\RegexRule;
use Catlyn\DataQualityBundle\Tests\Unit\RuleTestCase;

final class FormatRulesTest extends RuleTestCase
{
    public function testDataTypes(): void
    {
        $rule = new DataTypeRule();
        $this->assertPasses($rule, '42', ['expected' => 'integer']);
        $this->assertFails($rule, '4.2', ['expected' => 'integer']);
        $this->assertPasses($rule, '4.25', ['expected' => 'decimal']);
        $this->assertFails($rule, 'abc', ['expected' => 'decimal']);
        $this->assertPasses($rule, 'sales@example.com', ['expected' => 'email']);
        $this->assertFails($rule, 'sales@', ['expected' => 'email']);
        $this->assertPasses($rule, 'https://example.com/a', ['expected' => 'url']);
        $this->assertFails($rule, 'example dot com', ['expected' => 'url']);
        $this->assertPasses($rule, '{"a":1}', ['expected' => 'json']);
        $this->assertFails($rule, '{a:1}', ['expected' => 'json']);
        $this->assertPasses($rule, '#3347C7', ['expected' => 'hex_color']);
        $this->assertFails($rule, '3347C7Z', ['expected' => 'hex_color']);
        $this->assertPasses($rule, '2026-12-11', ['expected' => 'date']);
        $this->assertFails($rule, 'not a date', ['expected' => 'date']);
    }

    public function testAlphanumeric(): void
    {
        $rule = new AlphanumericRule();
        $this->assertPasses($rule, 'ABC123');
        $this->assertFails($rule, 'ABC 123');
        $this->assertPasses($rule, 'ABC 123', ['allow_spaces' => true]);
        $this->assertPasses($rule, 'AB-12_3', ['extra_chars' => '-_']);
        $this->assertFails($rule, 'AB#12');
        $this->assertFails($rule, '12345', ['charset' => 'alpha']);
        $this->assertFails($rule, 'abc', ['require_mix' => true]);
        $this->assertFails($rule, 'abc1', ['case' => 'upper']);
        $this->assertFails($rule, 'Grüße', ['charset' => 'alpha']);
        $this->assertPasses($rule, 'Grüße', ['charset' => 'alpha', 'letters' => 'unicode']);
    }

    public function testRegex(): void
    {
        $rule = new RegexRule();
        $this->assertPasses($rule, 'SKU-1001', ['pattern' => '^SKU-\d{4}$']);
        $this->assertFails($rule, 'sku-1001', ['pattern' => '^SKU-\d{4}$']);
        $this->assertPasses($rule, 'sku-1001', ['pattern' => '^SKU-\d{4}$', 'ignore_case' => true]);
        $this->assertFails($rule, 'contains TODO', ['pattern' => 'TODO', 'negate' => true]);
        self::assertArrayHasKey('pattern', $rule->validateOptions(['pattern' => '([a-z']));
        self::assertSame([], $rule->validateOptions(['pattern' => '^[A-Z]+$']));
    }

    public function testGtinChecksum(): void
    {
        self::assertTrue(GtinRule::checksumOk('4006381333931'));
        self::assertTrue(GtinRule::checksumOk('036000291452'));
        self::assertTrue(GtinRule::checksumOk('96385074'));
        self::assertFalse(GtinRule::checksumOk('4006381333932'));

        $rule = new GtinRule();
        $this->assertPasses($rule, '4006381333931');
        $this->assertPasses($rule, '400-6381-333931');
        $this->assertFails($rule, '4006381333932');
        $this->assertFails($rule, '12345');
        $this->assertFails($rule, 'ABCDEFGHIJKLM');
    }
}
