<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit\Engine;

use Catlyn\DataQualityBundle\Engine\QualityEvaluator;
use Catlyn\DataQualityBundle\Engine\RuleResult;
use Catlyn\DataQualityBundle\Model\Rule;
use PHPUnit\Framework\TestCase;

final class AggregateTest extends TestCase
{
    private function makeResult(float $weight, string $status, float $ratio, array $locales = [], bool $blocking = false): RuleResult
    {
        $rule = new Rule();
        $rule->weight = $weight;
        $rule->blocking = $blocking;

        return new RuleResult($rule, $status, $ratio, $locales);
    }

    public function testWeightedScore(): void
    {
        [$score, $passed, $total] = QualityEvaluator::aggregate([
            $this->makeResult(30, RuleResult::PASSED, 1.0),
            $this->makeResult(50, RuleResult::FAILED, 0.0),
            $this->makeResult(20, RuleResult::PARTIAL, 0.5),
        ], null);

        self::assertSame(40.0, $score);
        self::assertSame(40.0, $passed);
        self::assertSame(100.0, $total);
    }

    public function testSkippedRulesDoNotCount(): void
    {
        [$score] = QualityEvaluator::aggregate([
            $this->makeResult(10, RuleResult::PASSED, 1.0),
            $this->makeResult(90, RuleResult::NOT_APPLICABLE, 1.0),
            $this->makeResult(90, RuleResult::ERROR, 0.0),
            $this->makeResult(0, RuleResult::FAILED, 0.0),
        ], null);

        self::assertSame(100.0, $score);
    }

    public function testNoRulesScoresFull(): void
    {
        self::assertSame(100.0, QualityEvaluator::aggregate([], null)[0]);
    }

    public function testPerLocaleScore(): void
    {
        $results = [
            $this->makeResult(50, RuleResult::PARTIAL, 0.5, ['en' => 1.0, 'de' => 0.0]),
            $this->makeResult(50, RuleResult::PASSED, 1.0, ['' => 1.0]),
        ];

        self::assertSame(100.0, QualityEvaluator::aggregate($results, 'en')[0]);
        self::assertSame(50.0, QualityEvaluator::aggregate($results, 'de')[0]);
        self::assertSame(75.0, QualityEvaluator::aggregate($results, null)[0]);
    }

    public function testBlockingFailure(): void
    {
        self::assertTrue($this->makeResult(10, RuleResult::FAILED, 0.0, [], true)->isBlockingFailure());
        self::assertFalse($this->makeResult(10, RuleResult::PASSED, 1.0, [], true)->isBlockingFailure());
        self::assertFalse($this->makeResult(10, RuleResult::ERROR, 0.0, [], true)->isBlockingFailure());
    }
}
