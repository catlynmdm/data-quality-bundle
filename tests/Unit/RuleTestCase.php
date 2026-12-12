<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit;

use Catlyn\DataQualityBundle\Field\FieldValueResolver;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Model\Rule;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\RuleTypeInterface;
use PHPUnit\Framework\TestCase;
use Catlyn\Model\DataObject\Concrete;

abstract class RuleTestCase extends TestCase
{
    protected function context(?string $locale = null, string $label = 'Name'): RuleContext
    {
        $rule = new Rule();
        $rule->name = 'Test rule';
        $rule->fieldPath = 'name';

        return new RuleContext(
            $this->createMock(Concrete::class),
            $rule,
            new Profile(),
            $locale,
            $label,
            $this->createMock(FieldValueResolver::class),
        );
    }

    protected function check(RuleTypeInterface $type, mixed $value, array $options = []): RuleOutcome
    {
        $defaults = [];
        foreach ($type->getOptionFields() as $field) {
            if ($field->default !== null) {
                $defaults[$field->name] = $field->default;
            }
        }

        return $type->evaluate($value, $options + $defaults, $this->context());
    }

    protected function assertPasses(RuleTypeInterface $type, mixed $value, array $options = []): void
    {
        $outcome = $this->check($type, $value, $options);
        self::assertTrue($outcome->passed(), sprintf('Expected %s to pass, got: %s', var_export($value, true), (string) $outcome->message));
    }

    protected function assertFails(RuleTypeInterface $type, mixed $value, array $options = []): RuleOutcome
    {
        $outcome = $this->check($type, $value, $options);
        self::assertFalse($outcome->passed(), sprintf('Expected %s to fail.', var_export($value, true)));
        self::assertNotEmpty($outcome->message);

        return $outcome;
    }
}
