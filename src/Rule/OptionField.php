<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Catlyn\DataQualityBundle\I18n\Texts;

/**
 * Describes one rule option so the UI can render the form without custom JS.
 */
final class OptionField implements \JsonSerializable
{
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const NUMBER = 'number';
    public const INTEGER = 'integer';
    public const BOOLEAN = 'boolean';
    public const SELECT = 'select';
    public const TAGS = 'tags';
    public const FIELD = 'field';
    public const DATE = 'date';

    public bool $advanced = false;
    public mixed $default = null;
    public ?string $help = null;
    public ?string $placeholder = null;
    /** @var array<string,string> */
    public array $choices = [];
    /** Show only when another option has one of these values: ['option' => [values]] */
    public array $showIf = [];

    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type = self::TEXT,
        public readonly bool $required = false,
    ) {
    }

    public static function make(string $name, string $label, string $type = self::TEXT, bool $required = false): self
    {
        return new self($name, $label, $type, $required);
    }

    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    public function default(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    public function placeholder(string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function choices(array $choices): self
    {
        $this->choices = $choices;

        return $this;
    }

    public function advanced(bool $advanced = true): self
    {
        $this->advanced = $advanced;

        return $this;
    }

    public function showIf(string $option, array $values): self
    {
        $this->showIf = [$option => $values];

        return $this;
    }

    /** Label, help and choice labels are translated here; placeholders are example values and stay as they are. */
    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'label' => Texts::t($this->label),
            'type' => $this->type,
            'required' => $this->required,
            'advanced' => $this->advanced,
            'default' => $this->default,
            'help' => $this->help !== null ? Texts::t($this->help) : null,
            'placeholder' => $this->placeholder,
            'choices' => array_map(static fn ($k, $v) => ['value' => (string) $k, 'label' => Texts::t((string) $v)], array_keys($this->choices), $this->choices),
            'showIf' => $this->showIf ?: null,
        ];
    }
}
