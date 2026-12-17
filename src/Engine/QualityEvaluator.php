<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Engine;

use Catlyn\DataQualityBundle\Field\FieldCatalog;
use Catlyn\DataQualityBundle\Field\FieldPath;
use Catlyn\DataQualityBundle\Field\FieldValueResolver;
use Catlyn\DataQualityBundle\Field\ResolvedValues;
use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Model\Rule;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\RuleTypeInterface;
use Catlyn\DataQualityBundle\Rule\RuleTypeRegistry;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;
use Catlyn\Model\DataObject\AbstractObject;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Localizedfield;
use Catlyn\Tool;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Scores one object against one profile.
 *
 * score = sum(weight * ratio) / sum(weight) over applicable rules, 0..100.
 * Localized rules run per locale; their ratio is the share of locales that pass.
 */
class QualityEvaluator
{
    public function __construct(
        private readonly RuleTypeRegistry $types,
        private readonly FieldValueResolver $resolver,
        private readonly FieldCatalog $catalog,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function evaluate(Concrete $object, Profile $profile): Evaluation
    {
        $prevInherited = AbstractObject::getGetInheritedValues();
        $prevFallback = Localizedfield::getGetFallbackValues();
        AbstractObject::setGetInheritedValues(true);
        Localizedfield::setGetFallbackValues($profile->useFallbackLanguages);

        try {
            return $this->doEvaluate($object, $profile);
        } finally {
            AbstractObject::setGetInheritedValues($prevInherited);
            Localizedfield::setGetFallbackValues($prevFallback);
        }
    }

    /** Evaluate a single (possibly unsaved) rule, used by "Test this rule" in the UI. */
    public function evaluateRule(Concrete $object, Profile $profile, Rule $rule): RuleResult
    {
        $prevInherited = AbstractObject::getGetInheritedValues();
        $prevFallback = Localizedfield::getGetFallbackValues();
        AbstractObject::setGetInheritedValues(true);
        Localizedfield::setGetFallbackValues($profile->useFallbackLanguages);

        try {
            return $this->runRule($object, $profile, $rule, $this->profileLocales($profile));
        } finally {
            AbstractObject::setGetInheritedValues($prevInherited);
            Localizedfield::setGetFallbackValues($prevFallback);
        }
    }

    /** @return string[] */
    public function profileLocales(Profile $profile): array
    {
        $valid = Tool::getValidLanguages();

        return $profile->locales ? array_values(array_intersect($profile->locales, $valid)) : $valid;
    }

    private function doEvaluate(Concrete $object, Profile $profile): Evaluation
    {
        $locales = $this->profileLocales($profile);
        $results = [];
        foreach ($profile->getActiveRules() as $rule) {
            $results[] = $this->runRule($object, $profile, $rule, $locales);
        }

        [$score, $passed, $total] = self::aggregate($results, null);
        $localeScores = [];
        foreach ($locales as $locale) {
            $localeScores[$locale] = self::aggregate($results, $locale)[0];
        }

        return new Evaluation($profile, (int) $object->getId(), $score, $passed, $total, $localeScores, $results, time());
    }

    /**
     * @param RuleResult[] $results
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function aggregate(array $results, ?string $locale): array
    {
        $passed = 0.0;
        $total = 0.0;
        foreach ($results as $r) {
            if (!$r->counts() || $r->rule->weight <= 0) {
                continue;
            }
            $ratio = $r->ratio;
            if ($locale !== null && $r->localeRatios !== [] && !isset($r->localeRatios[''])) {
                if (!array_key_exists($locale, $r->localeRatios)) {
                    continue;
                }
                $ratio = $r->localeRatios[$locale];
            }
            $passed += $r->rule->weight * $ratio;
            $total += $r->rule->weight;
        }
        $score = $total > 0 ? round($passed / $total * 100, 2) : 100.0;

        return [$score, $passed, $total];
    }

    /** @param string[] $profileLocales */
    private function runRule(Concrete $object, Profile $profile, Rule $rule, array $profileLocales): RuleResult
    {
        $type = $this->types->get($rule->type);
        if ($type === null) {
            return new RuleResult($rule, RuleResult::ERROR, 0.0, [], [[
                'locale' => null, 'message' => Texts::t('Rule type "{type}" is not installed. This rule is skipped.', ['{type}' => $rule->type]),
            ]]);
        }
        if ($rule->fieldPath === '' && $type->requiresField()) {
            return new RuleResult($rule, RuleResult::ERROR, 0.0, [], [['locale' => null, 'message' => Texts::t('This rule has no field. It is skipped.')]]);
        }

        $label = $rule->fieldPath !== '' ? $this->catalog->label((string) $object->getClassId(), $rule->fieldPath) : $rule->name;
        $ratios = [];
        $failures = [];
        $applicable = false;

        foreach ($this->localesFor($object, $rule, $profileLocales) as $locale) {
            $context = new RuleContext($object, $rule, $profile, $locale, $label, $this->resolver);
            try {
                $outcome = $this->runOnce($type, $rule, $context, $locale);
            } catch (\Throwable $e) {
                $this->logger->error('Data quality rule {rule} failed on object {id}: {error}', [
                    'rule' => $rule->id, 'id' => $object->getId(), 'error' => $e->getMessage(), 'exception' => $e,
                ]);

                return new RuleResult($rule, RuleResult::ERROR, 0.0, [], [[
                    'locale' => $locale, 'message' => Texts::t('This rule could not run and is skipped: {error}', ['{error}' => mb_substr($e->getMessage(), 0, 300)]),
                ]]);
            }
            if (!$outcome->applicable) {
                continue;
            }
            $applicable = true;
            $ratios[$locale ?? ''] = $outcome->ratio;
            if ($outcome->message !== null && $outcome->ratio < 1.0) {
                $failures[] = ['locale' => $locale, 'message' => $outcome->message];
            }
        }

        if (!$applicable) {
            return new RuleResult($rule, RuleResult::NOT_APPLICABLE, 1.0);
        }
        $ratio = array_sum($ratios) / count($ratios);
        $status = $ratio >= 1.0 ? RuleResult::PASSED : ($ratio <= 0.0 ? RuleResult::FAILED : RuleResult::PARTIAL);

        return new RuleResult($rule, $status, $ratio, $ratios, $failures);
    }

    private function runOnce(RuleTypeInterface $type, Rule $rule, RuleContext $context, ?string $locale): RuleOutcome
    {
        $resolved = $rule->fieldPath !== ''
            ? $this->resolver->resolve($context->object, $rule->fieldPath, $locale)
            : ResolvedValues::single(null);

        if (!$resolved->applicable) {
            return RuleOutcome::notApplicable();
        }

        if (!$resolved->multiple) {
            $value = $resolved->values[0] ?? null;
            if ($type->skipsEmptyValues() && ValueNormalizer::isEmpty($value)) {
                return RuleOutcome::notApplicable();
            }

            return $type->evaluate($value, $rule->options, $context);
        }

        if (!$type->skipsEmptyValues()) {
            return $type->evaluate($resolved->values, $rule->options, $context);
        }

        // field collection: every filled item must pass
        $ratios = [];
        $message = null;
        foreach ($resolved->values as $i => $value) {
            if (ValueNormalizer::isEmpty($value)) {
                continue;
            }
            $outcome = $type->evaluate($value, $rule->options, $context);
            $ratios[] = $outcome->ratio;
            if ($message === null && $outcome->message !== null && $outcome->ratio < 1.0) {
                $message = Texts::t('Item {number}: {message}', ['{number}' => $i + 1, '{message}' => $outcome->message]);
            }
        }
        if ($ratios === []) {
            return RuleOutcome::notApplicable();
        }

        return RuleOutcome::partial(array_sum($ratios) / count($ratios), (string) $message);
    }

    /**
     * @param string[] $profileLocales
     *
     * @return array<?string>
     */
    private function localesFor(Concrete $object, Rule $rule, array $profileLocales): array
    {
        $restricted = $rule->locales ? array_values(array_intersect($rule->locales, $profileLocales)) : $profileLocales;

        return match ($rule->localeScope) {
            Rule::SCOPE_NONE => [null],
            Rule::SCOPE_EACH => $restricted ?: [null],
            default => $rule->fieldPath !== '' && $this->catalog->isLocalized((string) $object->getClassId(), FieldPath::parse($rule->fieldPath))
                ? ($restricted ?: [null])
                : [null],
        };
    }
}
