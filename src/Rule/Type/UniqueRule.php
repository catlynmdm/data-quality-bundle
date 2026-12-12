<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\Field\FieldPath;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;
use Doctrine\DBAL\Connection;

/**
 * Uniqueness across the class. Uses the query tables, so it only supports plain fields
 * (incl. localized), not bricks, collections or classification store keys.
 */
final class UniqueRule extends AbstractRuleType
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function getType(): string
    {
        return 'unique';
    }

    public function getLabel(): string
    {
        return 'Unique value';
    }

    public function getDescription(): string
    {
        return 'No other object of the same class may use the same value (e.g. SKU, EAN, URL key). Plain fields only.';
    }

    public function getCategory(): string
    {
        return 'Values';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('ignore_case', 'Ignore upper/lower case', OptionField::BOOLEAN)->default(true)->advanced(),
            OptionField::make('published_only', 'Compare with published objects only', OptionField::BOOLEAN)->default(false)->advanced(),
        ];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $path = FieldPath::parse($context->rule->fieldPath);
        if ($path->kind !== FieldPath::KIND_FIELD) {
            return RuleOutcome::notApplicable();
        }
        $scalar = ValueNormalizer::scalar($value);
        if (!is_scalar($scalar)) {
            return RuleOutcome::notApplicable();
        }

        $object = $context->object;
        $classId = $object->getClassId();
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $classId) || !preg_match('/^[A-Za-z0-9_]+$/', $path->field)) {
            return RuleOutcome::notApplicable();
        }
        $column = $this->db->quoteIdentifier($path->field);

        if ($context->locale !== null) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $context->locale)) {
                return RuleOutcome::notApplicable();
            }
            $table = $this->db->quoteIdentifier(sprintf('object_localized_query_%s_%s', $classId, $context->locale));
            $idColumn = 'q.ooo_id';
        } else {
            $table = $this->db->quoteIdentifier('object_query_'.$classId);
            $idColumn = 'q.oo_id';
        }

        $ignoreCase = (bool) ($options['ignore_case'] ?? true);
        $compare = $ignoreCase ? sprintf('LOWER(q.%s) = LOWER(:v)', $column) : sprintf('q.%s = :v', $column);
        $sql = sprintf('SELECT %s AS id FROM %s q', $idColumn, $table);
        if (!empty($options['published_only'])) {
            $sql .= sprintf(' INNER JOIN objects o ON o.id = %s AND o.published = 1', $idColumn);
        }
        $sql .= sprintf(' WHERE %s AND %s <> :id LIMIT 3', $compare, $idColumn);

        try {
            $ids = $this->db->fetchFirstColumn($sql, ['v' => (string) $scalar, 'id' => (int) $object->getId()]);
        } catch (\Throwable) {
            return RuleOutcome::notApplicable();
        }

        if ($ids === []) {
            return RuleOutcome::pass();
        }

        return RuleOutcome::fail($this->message($context, '{field} "{value}" is already used by object ID {ids}. Use a unique value.', [
            '{value}' => self::shorten($scalar), '{ids}' => implode(', ', $ids),
        ]));
    }
}
