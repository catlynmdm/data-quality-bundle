<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Service;

use Catlyn\DataQualityBundle\Field\FieldCatalog;
use Catlyn\DataQualityBundle\Field\FieldPath;
use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Model\Rule;
use Catlyn\DataQualityBundle\Repository\AuditLog;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleTypeRegistry;
use Doctrine\DBAL\Connection;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Tool;

/**
 * All writes to profiles and rules go through here: validation, audit log and stale marking.
 */
class ProfileManager
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly RuleTypeRegistry $types,
        private readonly FieldCatalog $catalog,
        private readonly AuditLog $audit,
        private readonly Connection $db,
    ) {
    }

    public function saveProfile(array $data, ?Profile $profile = null): Profile
    {
        $isNew = $profile === null;
        $profile ??= new Profile();
        $before = $isNew ? [] : $profile->toArray();

        $errors = [];
        $name = trim(self::text($data['name'] ?? $profile->name));
        if ($name === '') {
            $errors['name'] = Texts::t('Give the profile a name, for example "Web shop" or "Amazon".');
        } elseif (mb_strlen($name) > 190) {
            $errors['name'] = Texts::t('Use a shorter name (190 characters at most).');
        }

        $classId = self::text($data['classId'] ?? $profile->classId);
        if ($isNew || $classId !== $profile->classId) {
            if (!$isNew && $profile->rules) {
                $errors['classId'] = Texts::t('The class can\'t change once rules exist. Create a new profile instead.');
            } elseif ($classId === '' || !ClassDefinition::getById($classId)) {
                $errors['classId'] = Texts::t('Choose the class this profile checks.');
            }
        }

        // export and import match profiles by class and name, so two with the same name would overwrite each other
        if (!isset($errors['name']) && !isset($errors['classId']) && $this->nameTaken($classId, $name, $profile->id)) {
            $errors['name'] = Texts::t('Another profile of this class already has this name. Choose a different one.');
        }

        $locales = array_key_exists('locales', $data)
            ? array_values(array_unique(array_map(static fn ($l) => self::text($l), (array) $data['locales'])))
            : $profile->locales;
        $unknown = array_diff($locales, Tool::getValidLanguages());
        if ($unknown) {
            $errors['locales'] = Texts::t('These languages are not set up in the system: {languages}.', ['{languages}' => implode(', ', $unknown)]);
        }

        $pass = $profile->passThreshold;
        if (isset($data['passThreshold'])) {
            $pass = is_numeric($data['passThreshold']) ? (float) $data['passThreshold'] : \NAN;
        }
        if (!($pass >= 0 && $pass <= 100)) {
            $errors['passThreshold'] = Texts::t('The passing score must be a number between 0 and 100.');
        }
        $publish = $profile->publishThreshold;
        if (array_key_exists('publishThreshold', $data)) {
            $raw = $data['publishThreshold'];
            $publish = ($raw === null || $raw === '') ? null : (is_numeric($raw) ? (float) $raw : \NAN);
        }
        if ($publish !== null && !($publish >= 0 && $publish <= 100)) {
            $errors['publishThreshold'] = Texts::t('The publishing score must be a number between 0 and 100.');
        }

        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $profile->name = $name;
        $profile->classId = $classId;
        $profile->description = mb_substr(trim(self::text($data['description'] ?? $profile->description)), 0, 1000);
        $profile->locales = $locales;
        $profile->passThreshold = $pass;
        $profile->publishThreshold = $publish;
        $profile->blockPublish = (bool) ($data['blockPublish'] ?? $profile->blockPublish);
        $profile->useFallbackLanguages = (bool) ($data['useFallbackLanguages'] ?? $profile->useFallbackLanguages);
        $profile->active = (bool) ($data['active'] ?? $profile->active);

        $this->profiles->save($profile);
        if (!$isNew && self::scoringChanged($before, $profile->toArray())) {
            $this->scores->markStale((int) $profile->id);
        }
        $this->audit->log($isNew ? 'create' : 'update', 'profile', $profile->id, $profile->id,
            sprintf('%s profile "%s"', $isNew ? 'Created' : 'Updated', $profile->name),
            $isNew ? $profile->toArray() : ['before' => self::withoutRules($before), 'after' => self::withoutRules($profile->toArray())]);

        return $profile;
    }

    public function deleteProfile(Profile $profile): void
    {
        $this->profiles->delete($profile);
        $this->audit->log('delete', 'profile', $profile->id, null, sprintf('Deleted profile "%s" with %d rules', $profile->name, count($profile->rules)), $profile->toArray());
    }

    public function duplicateProfile(Profile $source, string $name): Profile
    {
        if ($this->nameTaken($source->classId, $name, null)) {
            throw new ValidationFailed(['name' => Texts::t('Another profile of this class already has this name. Choose a different one.')]);
        }

        return $this->db->transactional(function () use ($source, $name): Profile {
            $copy = clone $source;
            $copy->id = null;
            $copy->name = $name;
            $copy->rules = [];
            $this->profiles->save($copy);
            foreach ($source->rules as $rule) {
                $r = clone $rule;
                $r->id = null;
                $r->profileId = (int) $copy->id;
                $this->profiles->saveRule($r);
                $copy->rules[] = $r;
            }
            $this->audit->log('create', 'profile', $copy->id, $copy->id, sprintf('Duplicated "%s" as "%s"', $source->name, $name));

            return $copy;
        });
    }

    /** Validates a rule without saving it. */
    public function buildRule(Profile $profile, array $data, ?Rule $rule = null): Rule
    {
        $draft = Rule::fromArray($data, $rule ? clone $rule : new Rule());
        $draft->profileId = (int) $profile->id;
        $errors = [];

        $type = $this->types->get($draft->type);
        if ($type === null) {
            $errors['type'] = Texts::t('Choose what this rule should check.');
        }
        if ($draft->name === '') {
            $draft->name = $this->defaultName($profile, $draft);
        }
        if (mb_strlen($draft->name) > 190) {
            $errors['name'] = Texts::t('Use a shorter name (190 characters at most).');
        }

        if ($draft->fieldPath !== '') {
            if (!FieldPath::isValidSyntax($draft->fieldPath) || $this->catalog->get($profile->classId, $draft->fieldPath) === null) {
                $errors['fieldPath'] = Texts::t('This field does not exist in the class. Pick it from the list.');
            }
        } elseif ($type && $type->requiresField()) {
            $errors['fieldPath'] = Texts::t('Choose the field to check.');
        }

        if ($type) {
            $draft->options = $this->cleanOptions($type->getOptionFields(), $draft->options);
            foreach ($type->validateOptions($draft->options) as $key => $msg) {
                $errors['options.'.$key] = $msg;
            }
            foreach ($type->getOptionFields() as $field) {
                $value = $draft->options[$field->name] ?? '';
                if ($field->type === OptionField::FIELD && is_string($value) && $value !== '' && $this->catalog->get($profile->classId, $value) === null) {
                    $errors['options.'.$field->name] = Texts::t('This field does not exist in the class. Pick it from the list.');
                }
            }
        }

        if (!is_finite($draft->weight) || $draft->weight <= 0 || $draft->weight > 1000) {
            $errors['weight'] = Texts::t('Weight must be more than 0 and at most 1000.');
        }
        if (!in_array($draft->localeScope, [Rule::SCOPE_AUTO, Rule::SCOPE_EACH, Rule::SCOPE_NONE], true)) {
            $errors['localeScope'] = Texts::t('Choose how languages are checked.');
        }
        $unknown = array_diff($draft->locales, Tool::getValidLanguages());
        if ($unknown) {
            $errors['locales'] = Texts::t('These languages are not set up in the system: {languages}.', ['{languages}' => implode(', ', $unknown)]);
        }
        if ($draft->message !== null && mb_strlen($draft->message) > 500) {
            $errors['message'] = Texts::t('Keep the message under 500 characters.');
        }

        if ($errors) {
            throw new ValidationFailed($errors);
        }

        return $draft;
    }

    public function saveRule(Profile $profile, array $data, ?Rule $rule = null): Rule
    {
        $before = $rule?->toArray();
        $draft = $this->buildRule($profile, $data, $rule);
        $this->profiles->saveRule($draft);
        $this->scores->markStale((int) $profile->id);
        $this->audit->log($rule ? 'update' : 'create', 'rule', $draft->id, $profile->id,
            sprintf('%s rule "%s" (%s, weight %s)', $rule ? 'Updated' : 'Added', $draft->name, $draft->type, self::num($draft->weight)),
            $rule ? ['before' => $before, 'after' => $draft->toArray()] : $draft->toArray());

        return $draft;
    }

    /** @param array[] $rules */
    public function addRules(Profile $profile, array $rules): array
    {
        return $this->db->transactional(function () use ($profile, $rules): array {
            $saved = [];
            $errors = [];
            foreach ($rules as $i => $data) {
                if (!is_array($data)) {
                    $errors["rules.$i"] = Texts::t('This rule is not readable. Each rule must be an object with a type and a field.');
                    continue;
                }
                try {
                    $saved[] = $this->buildRule($profile, $data);
                } catch (ValidationFailed $e) {
                    foreach ($e->errors as $k => $m) {
                        $errors["rules.$i.$k"] = $m;
                    }
                }
            }
            if ($errors) {
                throw new ValidationFailed($errors);
            }
            foreach ($saved as $rule) {
                $this->profiles->saveRule($rule);
            }
            $this->scores->markStale((int) $profile->id);
            $this->audit->log('create', 'rule', null, $profile->id, sprintf('Added %d rules to "%s"', count($saved), $profile->name));

            return $saved;
        });
    }

    public function deleteRule(Profile $profile, Rule $rule): void
    {
        $this->profiles->deleteRule($rule);
        $this->scores->markStale((int) $profile->id);
        $this->audit->log('delete', 'rule', $rule->id, $profile->id, sprintf('Deleted rule "%s"', $rule->name), $rule->toArray());
    }

    public function reorder(Profile $profile, array $ids): void
    {
        $this->profiles->reorderRules((int) $profile->id, array_map('intval', $ids));
        $this->audit->log('reorder', 'rule', null, $profile->id, sprintf('Reordered rules of "%s"', $profile->name));
    }

    public function normalizeWeights(Profile $profile): void
    {
        $this->profiles->normalizeWeights($profile);
        $this->scores->markStale((int) $profile->id);
        $this->audit->log('update', 'rule', null, $profile->id, sprintf('Scaled weights of "%s" to 100%%', $profile->name));
    }

    private function defaultName(Profile $profile, Rule $rule): string
    {
        $type = $this->types->get($rule->type);
        $label = $rule->fieldPath !== '' ? $this->catalog->label($profile->classId, $rule->fieldPath) : '';

        return trim($label.' – '.Texts::t($type?->getLabel() ?? $rule->type), ' –');
    }

    /** Keep only declared options and cast them to their declared types. */
    private function cleanOptions(array $fields, array $options): array
    {
        $clean = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field->name, $options)) {
                continue;
            }
            $v = $options[$field->name];
            $clean[$field->name] = match ($field->type) {
                OptionField::BOOLEAN => filter_var($v, FILTER_VALIDATE_BOOL),
                OptionField::INTEGER => ($v === '' || $v === null) ? null : (is_numeric($v) ? (int) $v : $v),
                OptionField::NUMBER => ($v === '' || $v === null) ? null : (is_numeric($v) ? (float) $v : $v),
                OptionField::TAGS => array_values(array_filter(array_map(static fn ($x) => trim((string) $x), is_array($v) ? $v : preg_split('/\s*[\n,]\s*/', (string) $v)), static fn ($x) => $x !== '')),
                default => is_scalar($v) ? trim((string) $v) : '',
            };
        }

        return $clean;
    }

    private function nameTaken(string $classId, string $name, ?int $exceptId): bool
    {
        foreach ($this->profiles->findAll() as $other) {
            if ($other->id !== $exceptId && $other->classId === $classId && mb_strtolower($other->name) === mb_strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function scoringChanged(array $before, array $after): bool
    {
        foreach (['locales', 'passThreshold', 'useFallbackLanguages', 'active'] as $key) {
            if (($before[$key] ?? null) != ($after[$key] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private static function withoutRules(array $profile): array
    {
        unset($profile['rules']);

        return $profile;
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }
}
