<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Calculator;

use Catlyn\DataQualityBundle\Engine\QualityEvaluator;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\Model\DataObject\ClassDefinition\CalculatorClassInterface;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Data\CalculatedValue;

/**
 * Optional: add a "Calculated Value" field with calculator "@catlyn_data_quality.score_calculator"
 * to show and filter the score in the classic grid. A field named like "qualityScore_p3" uses profile 3,
 * otherwise the first active profile of the class.
 */
final class QualityScoreCalculator implements CalculatorClassInterface
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly QualityEvaluator $evaluator,
    ) {
    }

    public function compute(Concrete $object, CalculatedValue $context): string
    {
        try {
            $profiles = $this->profiles->findActiveForClass((string) $object->getClassId());
        } catch (\Throwable) {
            return '';
        }
        $wanted = preg_match('/_p(\d+)$/', $context->getFieldname(), $m) ? (int) $m[1] : null;
        foreach ($profiles as $profile) {
            if ($wanted === null || $profile->id === $wanted) {
                return number_format($this->evaluator->evaluate($object, $profile)->score, 2, '.', '');
            }
        }

        return '';
    }

    public function getCalculatedValueForEditMode(Concrete $object, CalculatedValue $context): string
    {
        $value = $this->compute($object, $context);

        return $value === '' ? '–' : rtrim(rtrim($value, '0'), '.').' %';
    }
}
