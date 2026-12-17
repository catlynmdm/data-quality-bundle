<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\I18n;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Translates user-facing texts. The English text is the key (domain "catlyn_data_quality",
 * catalogs in translations/), placeholders look like {name}.
 *
 * Texts::t() works everywhere, also in rule types and value objects that are not services:
 * the bundle registers the service instance on boot. Without it (unit tests) texts stay English.
 */
final class Texts
{
    public const DOMAIN = 'catlyn_data_quality';

    private static ?self $instance = null;

    public function __construct(
        private readonly LocaleResolver $locales,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public static function setInstance(?self $instance): void
    {
        self::$instance = $instance;
    }

    /** @param array<string,mixed> $params e.g. ['{field}' => 'Name'] */
    public static function t(string $text, array $params = []): string
    {
        return self::$instance !== null ? self::$instance->translate($text, $params) : self::format($text, $params);
    }

    /**
     * A name from the data model (class, field, group) in the interface language, looked up in the
     * admin translations like the classic admin and the workspace do; without one it stays as is.
     */
    /** The interface language of this request; English without the service (unit tests). */
    public static function language(): string
    {
        return self::$instance?->locale() ?? LocaleResolver::DEFAULT;
    }

    public static function label(string $name): string
    {
        return self::$instance !== null ? self::$instance->adminLabel($name) : $name;
    }

    public function adminLabel(string $name, ?string $locale = null): string
    {
        $locale ??= $this->locales->resolve();
        if ($this->translator === null || trim($name) === '') {
            return $name;
        }
        try {
            $label = $this->translator->trans($name, [], 'admin', $locale);
        } catch (\Throwable) {
            return $name;
        }

        return $label !== '' ? $label : $name;
    }

    /** @param array<string,mixed> $params */
    public function translate(string $text, array $params = [], ?string $locale = null): string
    {
        $locale ??= $this->locales->resolve();
        $params = self::stringify($params);
        if ($locale === LocaleResolver::DEFAULT || $this->translator === null || $text === '') {
            return self::format($text, $params);
        }
        try {
            return $this->translator->trans($text, $params, self::DOMAIN, $locale);
        } catch (\Throwable) {
            return self::format($text, $params);
        }
    }

    public function locale(): string
    {
        return $this->locales->resolve();
    }

    /** @param array<string,mixed> $params */
    public static function format(string $text, array $params = []): string
    {
        return $params ? strtr($text, self::stringify($params)) : $text;
    }

    /** @return array<string,string> */
    private static function stringify(array $params): array
    {
        return array_map(static fn ($v) => is_scalar($v) || $v instanceof \Stringable ? (string) $v : '', $params);
    }
}
